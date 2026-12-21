<?php

namespace App\Modules\FunctionalDocuments\Application;

use Closure;
use DOMDocument;
use DOMElement;
use DOMXPath;
use UnexpectedValueException;
use ZipArchive;

/** Modifie uniquement les parties Word qui contiennent des repères d'export. */
final class WordExportPackage
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const XML = 'http://www.w3.org/XML/1998/namespace';

    private const DOCUMENT = 'word/document.xml';

    private const PROTOTYPES = [
        'section' => ['section_name'],
        'equipment' => ['equipment_tag', 'equipment_description'],
        'rubric' => ['rubric_name'],
        'block_title' => ['block_title'],
        'paragraph' => ['paragraph_text'],
        'list_0' => ['list_item_level_0'],
        'list_1' => ['list_item_level_1'],
        'list_2' => ['list_item_level_2'],
        'change_entry' => ['history_revision', 'history_description'],
    ];

    /** @var array<string, DOMDocument> */
    private array $parts = [];

    /** @var array<string, DOMElement> */
    private array $prototypes = [];

    private array $numberedLists = [];

    private ?int $decimalAbstract = null;

    public function __construct(string $path)
    {
        app(ReadFunctionalDocx::class)->checkArchive($path);
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new UnexpectedValueException(__('Sélectionnez un document Word .docx valide.'));
        }

        try {
            $types = $this->readPart($zip, '[Content_Types].xml');
            $typeXPath = new DOMXPath($types);
            $typeXPath->registerNamespace('ct', 'http://schemas.openxmlformats.org/package/2006/content-types');
            if ($typeXPath->evaluate('string(/ct:Types/ct:Override[@PartName="/word/document.xml"]/@ContentType)')
                !== 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml') {
                throw new UnexpectedValueException(__('Sélectionnez un document Word .docx valide.'));
            }
            $this->validatePackagePart($types);

            $entries = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (isset($entries[strtolower($name)]) || str_contains($name, '\\') || preg_match('~(?:^/|:|(?:^|/)\.\.(?:/|$)|vba|activex|(?:^|/)embeddings/)~i', $name)) {
                    $this->unsupported();
                }
                $entries[strtolower($name)] = true;
                if (str_ends_with(strtolower($name), '.rels')) {
                    $this->validatePackagePart($this->readPart($zip, $name));
                }
                if (preg_match('~^word/(document|header\d*|footer\d*|settings|numbering|footnotes|endnotes)\.xml$~', $name)) {
                    $part = $this->readPart($zip, $name);
                    $this->validateFields($part);
                    $this->joinSplitTokens($part);
                    $this->parts[$name] = $part;
                }
            }
        } finally {
            $zip->close();
        }

        $document = $this->parts[self::DOCUMENT] ?? $this->missing('word/document.xml');
        $xpath = $this->xpath($document);
        $body = $this->bookmarkRange('functional_body');
        $history = $this->bookmarkRange('change_entry');
        if (count($history) !== 1 || in_array($history[0], $body, true)) {
            $this->missing('fb_change_entry');
        }
        foreach (self::PROTOTYPES as $name => $tokens) {
            $range = $this->bookmarkRange($name);
            if (count($range) !== 1 || ($name !== 'change_entry' && ! in_array($range[0], $body, true))) {
                $this->missing('fb_'.$name);
            }
            $this->requireTokens($tokens, $this->textNodes($xpath, $range[0]));
            $this->prototypes[$name] = $range[0];
        }
        if (count(array_unique(array_map(spl_object_id(...), $this->prototypes))) !== count(self::PROTOTYPES)) {
            $this->missing('fb_functional_body');
        }

        $this->requireTokens(['document_name', 'revision', 'revision_date'], $this->textNodes($xpath, $document));
        $headers = [];
        foreach ($this->parts as $name => $part) {
            if (str_starts_with($name, 'word/header')) {
                array_push($headers, ...$this->textNodes($this->xpath($part), $part));
            }
        }
        $this->requireTokens(['document_name', 'client_name', 'ref', 'code'], $headers);
        $this->parts['word/settings.xml'] ?? $this->missing('word/settings.xml');
        $this->parts['word/numbering.xml'] ?? $this->missing('word/numbering.xml');

        for ($level = 0; $level < 3; $level++) {
            $number = $xpath->evaluate('string(w:pPr/w:numPr/w:numId/@w:val)', $this->prototypes['list_'.$level]);
            if (preg_match('/^\d+$/D', $number) !== 1 || $this->listLevel((int) $number, $level) === null) {
                $this->missing('fb_list_'.$level);
            }
        }
    }

    public static function withCopy(string $contents, Closure $callback): mixed
    {
        $path = tempnam(sys_get_temp_dir(), 'word-export-');
        if ($path === false) {
            throw new UnexpectedValueException(__('Impossible de générer le document Word.'));
        }
        try {
            if (file_put_contents($path, $contents) !== strlen($contents)) {
                throw new UnexpectedValueException(__('Impossible de générer le document Word.'));
            }

            return $callback($path);
        } finally {
            unlink($path);
        }
    }

    /** @param iterable<array{style: string, text: array<string, string>, level?: int, bullet?: bool, numbered_list?: ?string, change?: ?string, inline?: array<string, list<array{text: string, change?: string}>>}> $paragraphs */
    public function render(string $path, array $metadata, array $history, iterable $paragraphs): void
    {
        foreach ($this->parts as $part) {
            $this->replaceText($this->xpath($part), $part, $metadata);
        }

        $body = $this->bookmarkRange('functional_body');
        $this->replaceRange($body, $paragraphs);
        $this->clearTemplateTocResults();
        $this->replaceRange([$this->prototypes['change_entry']], array_map(fn (array $text): array => [
            'style' => 'change_entry', 'text' => $text,
        ], $history));

        $settings = $this->parts['word/settings.xml'];
        $update = $this->xpath($settings)->query('/w:settings/w:updateFields')->item(0);
        if (! $update instanceof DOMElement) {
            $update = $settings->createElementNS(self::W, 'w:updateFields');
            $successor = $this->xpath($settings)->query('/w:settings/*[self::w:hdrShapeDefaults or self::w:footnotePr or self::w:endnotePr or self::w:compat or self::w:rsids]')->item(0);
            $settings->documentElement->insertBefore($update, $successor);
        }
        $update->setAttributeNS(self::W, 'w:val', 'true');

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new UnexpectedValueException(__('Impossible de générer le document Word.'));
        }
        try {
            foreach ($this->parts as $name => $part) {
                if (! $zip->addFromString($name, $part->saveXML())) {
                    throw new UnexpectedValueException(__('Impossible de générer le document Word.'));
                }
            }
        } finally {
            if (! $zip->close()) {
                throw new UnexpectedValueException(__('Impossible de générer le document Word.'));
            }
        }
    }

    private function replaceRange(array $range, iterable $paragraphs): void
    {
        $anchor = $range[0];
        $document = $anchor->ownerDocument;
        $xpath = $this->xpath($document);
        foreach ($paragraphs as $data) {
            $paragraph = $this->prototypes[$data['style']]->cloneNode(true);
            foreach ($xpath->query('.//w:bookmarkStart|.//w:bookmarkEnd|.//w:proofErr', $paragraph) as $marker) {
                $marker->parentNode->removeChild($marker);
            }
            $attributes = $paragraph->attributes;
            for ($index = $attributes->length - 1; $index >= 0; $index--) {
                $attribute = $attributes->item($index);
                if (in_array($attribute->localName, ['paraId', 'textId'], true)) {
                    $paragraph->removeAttributeNode($attribute);
                }
            }
            if (isset($data['level'])) {
                $this->formatListParagraph($xpath, $paragraph, $data);
            }
            $this->replaceText($xpath, $paragraph, $data['text'], $data['inline'] ?? []);
            if (isset($data['change'])) {
                $this->formatRevisionText($xpath, $paragraph, $data['change'] === 'deleted');
            }
            $anchor->parentNode->insertBefore($paragraph, $anchor);
        }

        foreach ($range as $original) {
            $original->parentNode->removeChild($original);
        }
    }

    private function formatRevisionText(DOMXPath $xpath, DOMElement $paragraph, bool $deleted): void
    {
        foreach ($xpath->query('.//w:r[w:t[string-length(.) > 0]]', $paragraph) as $run) {
            $this->formatRevisionRun($xpath, $run, $deleted);
        }
    }

    /** Le style du paragraphe et les propriétés du modèle restent sur le texte. */
    private function formatRevisionRun(DOMXPath $xpath, DOMElement $run, bool $deleted): void
    {
        $document = $run->ownerDocument;
        $properties = $xpath->query('w:rPr', $run)->item(0)
            ?? $run->insertBefore($document->createElementNS(self::W, 'w:rPr'), $run->firstChild);
        $color = $xpath->query('w:color', $properties)->item(0)
            ?? $properties->appendChild($document->createElementNS(self::W, 'w:color'));
        foreach (['themeColor', 'themeTint', 'themeShade'] as $attribute) {
            $color->removeAttributeNS(self::W, $attribute);
        }
        $color->setAttributeNS(self::W, 'w:val', 'FF0000');

        $strike = $xpath->query('w:strike', $properties)->item(0);
        if ($deleted) {
            $strike ??= $properties->insertBefore($document->createElementNS(self::W, 'w:strike'), $color);
        }
        $strike?->setAttributeNS(self::W, 'w:val', $deleted ? '1' : '0');
        $xpath->query('w:dstrike', $properties)->item(0)?->setAttributeNS(self::W, 'w:val', '0');
    }

    private function formatListParagraph(DOMXPath $xpath, DOMElement $paragraph, array $data): void
    {
        $num = $xpath->query('w:pPr/w:numPr/w:numId', $paragraph)->item(0);
        $level = $xpath->query('w:pPr/w:numPr/w:ilvl', $paragraph)->item(0);
        $original = (int) $num->getAttributeNS(self::W, 'val');
        $depth = $data['level'];
        $definition = $this->listLevel($original, $depth);
        if ($data['bullet']) {
            if ($data['numbered_list'] !== null) {
                $num->setAttributeNS(self::W, 'w:val', $this->numberedList($data['numbered_list'], $definition));
            }
            $level->setAttributeNS(self::W, 'w:val', (string) ($definition ? $depth : min($depth, 2)));

            return;
        }

        $properties = $num->parentNode->parentNode;
        $properties->removeChild($num->parentNode);
        $indent = $definition ? $this->xpath($definition->ownerDocument)->query('w:pPr/w:ind', $definition)->item(0) : null;
        if ($indent instanceof DOMElement && ! $xpath->query('w:ind', $properties)->length) {
            $copy = $paragraph->ownerDocument->importNode($indent, true);
            $copy->removeAttributeNS(self::W, 'hanging');
            $successor = $xpath->query('w:contextualSpacing|w:mirrorIndents|w:suppressOverlap|w:jc|w:textDirection|w:rPr', $properties)->item(0);
            $properties->insertBefore($copy, $successor);
        }
    }

    private function numberedList(string $key, DOMElement $definition): string
    {
        if (isset($this->numberedLists[$key])) {
            return $this->numberedLists[$key];
        }

        $document = $this->parts['word/numbering.xml'];
        $root = $document->documentElement;
        $xpath = $this->xpath($document);
        if ($this->decimalAbstract === null) {
            $this->decimalAbstract = $this->nextId($xpath, '/w:numbering/w:abstractNum/@w:abstractNumId');
            $abstract = $document->createElementNS(self::W, 'w:abstractNum');
            $abstract->setAttributeNS(self::W, 'w:abstractNumId', (string) $this->decimalAbstract);
            $level = $definition->cloneNode(true);
            foreach (['start' => '1', 'numFmt' => 'decimal', 'lvlText' => '%1.'] as $name => $value) {
                $xpath->query('w:'.$name, $level)->item(0)?->setAttributeNS(self::W, 'w:val', $value);
            }
            $properties = $xpath->query('w:rPr', $level)->item(0);
            if ($properties) {
                $level->removeChild($properties);
            }
            $abstract->appendChild($level);
            $root->insertBefore($abstract, $xpath->query('/w:numbering/w:num')->item(0));
        }

        $id = (string) $this->nextId($xpath, '/w:numbering/w:num/@w:numId');
        $number = $document->createElementNS(self::W, 'w:num');
        $number->setAttributeNS(self::W, 'w:numId', $id);
        $reference = $document->createElementNS(self::W, 'w:abstractNumId');
        $reference->setAttributeNS(self::W, 'w:val', (string) $this->decimalAbstract);
        $number->appendChild($reference);
        $root->appendChild($number);

        return $this->numberedLists[$key] = $id;
    }

    private function nextId(DOMXPath $xpath, string $query): int
    {
        return 1 + max([0, ...array_map(fn ($attribute): int => (int) $attribute->value, iterator_to_array($xpath->query($query)))]);
    }

    private function listLevel(int $number, int $depth): ?DOMElement
    {
        $xpath = $this->xpath($this->parts['word/numbering.xml']);
        $abstract = $xpath->evaluate("string(/w:numbering/w:num[@w:numId='$number']/w:abstractNumId/@w:val)");
        if (preg_match('/^\d+$/D', $abstract) !== 1) {
            return null;
        }

        return $xpath->query("/w:numbering/w:abstractNum[@w:abstractNumId='$abstract']/w:lvl[@w:ilvl='$depth']")->item(0);
    }

    /** @return list<DOMElement> */
    private function bookmarkRange(string $name): array
    {
        $document = $this->parts[self::DOCUMENT];
        $xpath = $this->xpath($document);
        $starts = $xpath->query("/w:document/w:body/w:p/w:bookmarkStart[@w:name='fb_$name']");
        if ($starts->length !== 1) {
            $this->missing('fb_'.$name);
        }
        $start = $starts->item(0);
        $id = $start->getAttributeNS(self::W, 'id');
        if (preg_match('/^\d+$/D', $id) !== 1) {
            $this->missing('fb_'.$name);
        }
        $ends = $xpath->query("/w:document/w:body/w:p/w:bookmarkEnd[@w:id='$id']");
        if ($ends->length !== 1) {
            $this->missing('fb_'.$name);
        }
        $end = $ends->item(0)->parentNode;
        $paragraphs = [];
        for ($node = $start->parentNode; $node instanceof DOMElement && $node->localName === 'p'; $node = $node->nextElementSibling) {
            $paragraphs[] = $node;
            if ($node === $end) {
                return $paragraphs;
            }
        }
        $this->missing('fb_'.$name);
    }

    private function readPart(ZipArchive $zip, string $name): DOMDocument
    {
        $xml = $zip->getFromName($name);
        $part = new DOMDocument;
        if (! is_string($xml) || ! $part->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) || $part->doctype !== null) {
            $this->unsupported();
        }

        return $part;
    }

    private function validatePackagePart(DOMDocument $part): void
    {
        foreach ($part->documentElement->childNodes as $child) {
            if ($child instanceof DOMElement && (strcasecmp($child->getAttribute('TargetMode'), 'External') === 0
                || preg_match('~macroenabled|activex|oleobject|/package$|/afchunk$~i', $child->getAttribute('ContentType').' '.$child->getAttribute('Type')))) {
                $this->unsupported();
            }
        }
    }

    private function validateFields(DOMDocument $part): void
    {
        $xpath = $this->xpath($part);
        if ($xpath->query('//w:object|//w:altChunk|//w:control')->length) {
            $this->unsupported();
        }
        foreach ($xpath->query('//w:instrText|//w:fldSimple/@w:instr') as $field) {
            if (preg_match('/^\s*(TOC|PAGE|NUMPAGES|SECTIONPAGES|PAGEREF|FILENAME)\b/i', $field->textContent) !== 1) {
                $this->unsupported();
            }
        }
    }

    private function xpath(DOMDocument $part): DOMXPath
    {
        $xpath = new DOMXPath($part);
        $xpath->registerNamespace('w', self::W);

        return $xpath;
    }

    /** Drop cached template entries while preserving the original native TOC instruction. */
    private function clearTemplateTocResults(): void
    {
        $xpath = $this->xpath($this->parts[self::DOCUMENT]);
        foreach ($xpath->query('//w:sdtContent/w:p/w:r/w:instrText[starts-with(concat(normalize-space(.), " "), "TOC ")]') as $instruction) {
            $first = $instruction->parentNode->parentNode;
            $separator = $xpath->query('following-sibling::w:r/w:fldChar[@w:fldCharType="separate"]', $instruction->parentNode)->item(0);
            if (! $separator) {
                continue;
            }

            $depth = 1;
            $started = false;
            foreach ($xpath->query('.//w:fldChar', $first->parentNode) as $field) {
                if (! $started) {
                    $started = $field === $separator;

                    continue;
                }

                $type = $field->getAttributeNS(self::W, 'fldCharType');
                $depth += match ($type) {
                    'begin' => 1,
                    'end' => -1,
                    default => 0,
                };
                if ($depth === 0) {
                    $this->clearTocFieldCache($separator->parentNode, $field->parentNode);

                    break;
                }
            }
        }
    }

    private function clearTocFieldCache(DOMElement $separator, DOMElement $end): void
    {
        $first = $separator->parentNode;
        $last = $end->parentNode;
        if ($first->parentNode !== $last->parentNode) {
            return;
        }

        for ($node = $separator->nextSibling; $node && $node !== $end; $node = $next) {
            $next = $node->nextSibling;
            $first->removeChild($node);
        }
        if ($first === $last) {
            return;
        }

        for ($paragraph = $first->nextSibling; $paragraph && $paragraph !== $last; $paragraph = $next) {
            $next = $paragraph->nextSibling;
            $first->parentNode->removeChild($paragraph);
        }
        for ($node = $last->firstChild; $node && $node !== $end; $node = $next) {
            $next = $node->nextSibling;
            if ($node->localName !== 'pPr') {
                $last->removeChild($node);
            }
        }
    }

    /** Word may split a repère at spelling or formatting boundaries. */
    private function joinSplitTokens(DOMDocument $part): void
    {
        $xpath = $this->xpath($part);
        foreach ($xpath->query('//w:p') as $paragraph) {
            $nodes = [];
            foreach ($xpath->query('w:r/*|w:hyperlink/w:r/*|w:sdt/w:sdtContent/w:r/*', $paragraph) as $child) {
                if ($child->namespaceURI !== self::W || $child->localName === 'rPr') {
                    continue;
                }
                if ($child->localName === 't') {
                    if ($child->textContent !== '') {
                        $nodes[] = $child;
                    }

                    continue;
                }

                // Preserve visible boundaries such as a tab, a line break or a field.
                $this->joinTokensInText($nodes);
                $nodes = [];
            }
            $this->joinTokensInText($nodes);
        }
    }

    /** @param list<DOMElement> $nodes */
    private function joinTokensInText(array $nodes): void
    {
        if (count($nodes) < 2) {
            return;
        }

        $text = '';
        $offsets = [];
        foreach ($nodes as $node) {
            $offsets[] = strlen($text);
            $text .= $node->textContent;
        }

        preg_match_all('/\$\{[a-z][a-z0-9_]*\}/', $text, $matches, PREG_OFFSET_CAPTURE);
        $tail = count($nodes) - 1;
        foreach (array_reverse($matches[0]) as [$token, $start]) {
            $end = $start + strlen($token) - 1;
            while ($offsets[$tail] > $end) {
                $tail--;
            }
            $head = $tail;
            while ($offsets[$head] > $start) {
                $head--;
            }
            if ($head !== $tail) {
                $nodes[$head]->textContent = substr($nodes[$head]->textContent, 0, $start - $offsets[$head]).$token;
                $nodes[$head]->setAttributeNS(self::XML, 'xml:space', 'preserve');
                for ($index = $head + 1; $index < $tail; $index++) {
                    $nodes[$index]->textContent = '';
                }
                $nodes[$tail]->textContent = substr($nodes[$tail]->textContent, $end + 1 - $offsets[$tail]);
                $nodes[$tail]->setAttributeNS(self::XML, 'xml:space', 'preserve');
            }
            $tail = $head;
        }
    }

    private function textNodes(DOMXPath $xpath, DOMDocument|DOMElement $element): array
    {
        return iterator_to_array($xpath->query('.//w:t', $element));
    }

    private function requireTokens(array $tokens, array $nodes): void
    {
        foreach ($tokens as $token) {
            foreach ($nodes as $node) {
                if (str_contains($node->textContent, '${'.$token.'}')) {
                    continue 2;
                }
            }
            $this->missing('${'.$token.'}');
        }
    }

    private function replaceText(DOMXPath $xpath, DOMDocument|DOMElement $element, array $values, array $inline = []): void
    {
        $map = [];
        foreach ($values as $key => $value) {
            $map['${'.$key.'}'] = $this->xmlText((string) $value);
        }
        $inlineMap = [];
        foreach ($inline as $key => $spans) {
            $inlineMap['${'.$key.'}'] = $spans;
        }

        $inlineMarkers = array_fill_keys(array_keys($inlineMap), '');
        foreach ($this->textNodes($xpath, $element) as $node) {
            if ($inlineMarkers !== [] && strtr($node->textContent, $inlineMarkers) !== $node->textContent) {
                $segments = [];
                foreach (preg_split('/(\$\{[a-z0-9_]+\})/', $node->textContent, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $part) {
                    array_push($segments, ...($inlineMap[$part] ?? [['text' => $map[$part] ?? $part]]));
                }
                $this->replaceWithRuns($xpath, $node, $segments);

                continue;
            }

            $text = strtr($node->textContent, $map);
            if ($node->textContent !== $text) {
                $this->insertRunText($node->parentNode, $text, $node);
                $node->parentNode->removeChild($node);
            }
        }
    }

    private function replaceWithRuns(DOMXPath $xpath, DOMElement $node, array $segments): void
    {
        $run = $node->parentNode;
        $parent = $run->parentNode;
        $properties = $xpath->query('w:rPr', $run)->item(0);
        $cloneRun = function () use ($run, $properties): DOMElement {
            $copy = $run->cloneNode(false);
            if ($properties !== null) {
                $copy->appendChild($properties->cloneNode(true));
            }

            return $copy;
        };

        // Un même run peut porter d'autres textes ou sauts de ligne après le marqueur.
        $next = $run->nextSibling;
        if ($node->nextSibling !== null) {
            $tail = $cloneRun();
            while ($node->nextSibling !== null) {
                $tail->appendChild($node->nextSibling);
            }
            $parent->insertBefore($tail, $next);
            $next = $tail;
        }

        foreach ($segments as $segment) {
            $text = $this->xmlText($segment['text']);
            if ($text === '') {
                continue;
            }
            $copy = $cloneRun();
            $this->insertRunText($copy, $text);
            if (isset($segment['change'])) {
                $this->formatRevisionRun($xpath, $copy, $segment['change'] === 'deleted');
            }
            $parent->insertBefore($copy, $next);
        }

        $run->removeChild($node);
        if ($run->firstChild === null || ($run->childNodes->length === 1 && $run->firstChild === $properties)) {
            $parent->removeChild($run);
        }
    }

    private function xmlText(string $text): string
    {
        return preg_replace('/[^\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text) ?? '';
    }

    private function insertRunText(DOMElement $run, string $text, ?DOMElement $before = null): void
    {
        $document = $run->ownerDocument;
        foreach (preg_split('/\R/u', $text) as $index => $line) {
            if ($index > 0) {
                $run->insertBefore($document->createElementNS(self::W, 'w:br'), $before);
            }
            $replacement = $document->createElementNS(self::W, 'w:t');
            $replacement->setAttributeNS(self::XML, 'xml:space', 'preserve');
            $replacement->appendChild($document->createTextNode($line));
            $run->insertBefore($replacement, $before);
        }
    }

    private function missing(string $name): never
    {
        throw new UnexpectedValueException(__('Repère Word absent ou mal placé : :name.', ['name' => $name]));
    }

    private function unsupported(): never
    {
        throw new UnexpectedValueException(__('Le modèle Word contient des éléments externes ou actifs non pris en charge.'));
    }
}
