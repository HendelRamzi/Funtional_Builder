<?php

namespace App\Modules\FunctionalDocuments\Application;

use DOMElement;
use DOMXPath;
use PhpOffice\PhpWord\Shared\XMLReader;
use Throwable;
use UnexpectedValueException;
use ZipArchive;

/** Conserve les styles et les niveaux natifs du document Word. */
final class ReadFunctionalDocx
{
    public const int MAX_KILOBYTES = 5120;

    public function lines(string $path): array
    {
        $this->checkArchive($path);
        $previous = libxml_use_internal_errors(true);
        try {
            $reader = new XMLReader;
            $document = $reader->getDomFromZip($path, 'word/document.xml');
            if ($document === false || ! $document->documentElement instanceof DOMElement) {
                throw new UnexpectedValueException('Ce fichier Word ne peut pas être lu.');
            }
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('w', $document->documentElement->namespaceURI);
            $styles = $this->styles($reader, $path);
            $lines = $this->elements($xpath, $xpath->query('/w:document/w:body/*'), $styles);
        } catch (Throwable $exception) {
            throw new UnexpectedValueException('Ce fichier Word ne peut pas être lu.', previous: $exception);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if ($lines === []) {
            throw new UnexpectedValueException('Le document Word ne contient aucun texte lisible.');
        }
        if (count($lines) > 3000) {
            throw new UnexpectedValueException('Le document contient trop de lignes pour cet aperçu.');
        }

        return $lines;
    }

    private function styles(XMLReader $reader, string $path): array
    {
        $document = $reader->getDomFromZip($path, 'word/styles.xml');
        if ($document === false || $document->documentElement === null) {
            return [];
        }

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('w', $document->documentElement->namespaceURI);
        $styles = [];
        foreach ($xpath->query('/w:styles/w:style') as $style) {
            $id = $xpath->evaluate('string(@w:styleId)', $style);
            $styles[$id] = [
                'name' => $xpath->evaluate('string(w:name/@w:val)', $style),
                'parent' => $xpath->evaluate('string(w:basedOn/@w:val)', $style),
                'outline' => $xpath->evaluate('string(w:pPr/w:outlineLvl/@w:val)', $style),
                'list' => $xpath->evaluate('string(w:pPr/w:numPr/w:numId/@w:val)', $style),
                'depth' => $xpath->evaluate('string(w:pPr/w:numPr/w:ilvl/@w:val)', $style),
            ];
        }

        return $styles;
    }

    private function elements(DOMXPath $xpath, iterable $nodes, array $styles): array
    {
        $lines = [];
        foreach ($nodes as $node) {
            if ($node->localName === 'tbl') {
                foreach ($xpath->query('w:tr', $node) as $row) {
                    $cells = [];
                    foreach ($xpath->query('w:tc', $row) as $cell) {
                        $cells[] = $this->elements($xpath, $xpath->query('w:p|w:tbl|w:sdt', $cell), $styles);
                    }
                    $parts = array_merge(...$cells);
                    if (count(array_filter($cells)) > 1 && ! array_filter($parts, fn (array $line): bool => $line['heading'] !== null || $line['depth'] !== null)) {
                        $parts = [[
                            'text' => implode(' — ', array_map(fn (array $cell): string => implode(' ', array_column($cell, 'text')), array_filter($cells))),
                            'heading' => null, 'depth' => null, 'list' => null, 'kind' => 'table',
                        ]];
                    }
                    array_push($lines, ...$parts);
                }
            } elseif ($node->localName === 'sdt') {
                $gallery = $xpath->evaluate('string(w:sdtPr/w:docPartObj/w:docPartGallery/@w:val)', $node);
                if (! in_array(WordRubricContent::label($gallery), ['table of contents', 'table des matieres', 'tabla de contenido', 'tabla de contenidos', 'index', 'indice'], true)
                    && ! $this->hasIndexField($xpath, $node)) {
                    array_push($lines, ...$this->elements($xpath, $xpath->query('w:sdtContent/*', $node), $styles));
                }
            } elseif ($node->localName === 'p' && ($line = $this->paragraph($xpath, $node, $styles)) !== null) {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    private function paragraph(DOMXPath $xpath, DOMElement $node, array $styles): ?array
    {
        if ($this->hasIndexField($xpath, $node)) {
            return null;
        }

        $text = '';
        foreach ($xpath->query('.//w:t|.//w:tab|.//w:br|.//w:cr', $node) as $part) {
            $text .= match ($part->localName) {
                'tab' => "\t",
                'br', 'cr' => "\n",
                default => $part->textContent,
            };
        }
        $text = trim($text);

        $styleId = $xpath->evaluate('string(w:pPr/w:pStyle/@w:val)', $node);
        $outline = $xpath->evaluate('string(w:pPr/w:outlineLvl/@w:val)', $node);
        $list = $xpath->evaluate('string(w:pPr/w:numPr/w:numId/@w:val)', $node);
        $depth = $xpath->evaluate('string(w:pPr/w:numPr/w:ilvl/@w:val)', $node);
        $heading = null;
        $seen = [];
        // Le nom, l'identifiant et le niveau sont tous utilisés par les modèles Word.
        while ($styleId !== '' && ! isset($seen[$styleId])) {
            $seen[$styleId] = true;
            $style = $styles[$styleId] ?? [];
            $outline = $outline !== '' ? $outline : ($style['outline'] ?? '');
            $list = $list !== '' ? $list : ($style['list'] ?? '');
            $depth = $depth !== '' ? $depth : ($style['depth'] ?? '');
            foreach ([$styleId, $style['name'] ?? ''] as $name) {
                $name = str_replace(' ', '', WordRubricContent::label($name));
                if (preg_match('/^(?:toc|index)(?:heading|[1-9])$/', $name)) {
                    return null;
                }
                if (preg_match('/^(?:heading|titre|titulo|encabezado)0*([1-9])$/', $name, $match)) {
                    $heading ??= (int) $match[1];
                }
            }
            $styleId = $style['parent'] ?? '';
        }
        if ($heading === null && $outline !== '' && (int) $outline < 9) {
            $heading = (int) $outline + 1;
        }
        if ($text === '' && ($heading === null || $heading > 3)) {
            return null;
        }
        $isList = $heading === null && (($list !== '' && $list !== '0') || ($list === '' && $depth !== ''));

        return [
            'text' => $text, 'heading' => $heading,
            'depth' => $isList ? (int) $depth : null,
            'list' => $isList ? $list : null,
            'kind' => $isList ? 'list' : 'paragraph',
        ];
    }

    private function hasIndexField(DOMXPath $xpath, DOMElement $node): bool
    {
        foreach ($xpath->query('.//w:instrText|.//w:fldSimple/@w:instr', $node) as $instruction) {
            if (preg_match('/^\s*(?:TOC|INDEX)\b/i', $instruction->textContent)) {
                return true;
            }
        }

        return false;
    }

    private function checkArchive(string $path): void
    {
        $archive = new ZipArchive;
        if ($archive->open($path, ZipArchive::RDONLY) !== true) {
            throw new UnexpectedValueException('Sélectionnez un document Word .docx valide.');
        }

        try {
            if ($archive->locateName('[Content_Types].xml') === false || $archive->locateName('word/document.xml') === false || $archive->locateName('_rels/.rels') === false) {
                throw new UnexpectedValueException('Sélectionnez un document Word .docx valide.');
            }
            $size = 0;
            for ($index = 0; $index < $archive->numFiles; $index++) {
                $entry = $archive->statIndex($index);
                $size += $entry['size'];
                if ($archive->numFiles > 1000 || $size > 40 * 1024 * 1024) {
                    throw new UnexpectedValueException('Le document Word est trop volumineux une fois décompressé.');
                }
                if (preg_match('/\.(xml|rels)$/i', $entry['name'])) {
                    if ($entry['size'] > 8 * 1024 * 1024) {
                        throw new UnexpectedValueException('Une partie du document Word est trop volumineuse.');
                    }
                    $xml = $archive->getFromIndex($index);
                    if ($xml === false || preg_match('/<!\s*(DOCTYPE|ENTITY)\b/i', str_replace("\0", '', $xml))) {
                        throw new UnexpectedValueException('Le document contient une structure XML non prise en charge.');
                    }
                }
            }
        } finally {
            $archive->close();
        }
    }
}
