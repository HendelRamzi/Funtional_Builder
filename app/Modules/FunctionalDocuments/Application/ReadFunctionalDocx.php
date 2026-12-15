<?php

namespace App\Modules\FunctionalDocuments\Application;

use PhpOffice\PhpWord\Element\AbstractElement;
use PhpOffice\PhpWord\Element\ListItem;
use PhpOffice\PhpWord\Element\ListItemRun;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\Element\TextBreak;
use PhpOffice\PhpWord\Element\Title;
use PhpOffice\PhpWord\Reader\Word2007;
use Throwable;
use UnexpectedValueException;
use ZipArchive;

/** Extrait le texte dans l'ordre du corps Word, avec les titres et niveaux de liste. */
final class ReadFunctionalDocx
{
    public const int MAX_KILOBYTES = 5120;

    /** @return list<array{text: string, depth: int|null, heading: int|null}> */
    public function lines(string $path): array
    {
        $this->checkArchive($path);
        $previous = libxml_use_internal_errors(true);
        try {
            $document = (new Word2007)->setImageLoading(false)->load($path);
        } catch (Throwable $exception) {
            throw new UnexpectedValueException('Ce fichier Word ne peut pas être lu.', previous: $exception);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $lines = [];
        foreach ($document->getSections() as $section) {
            foreach ($this->elements($section->getElements()) as $line) {
                if (count($lines) >= 3000) {
                    throw new UnexpectedValueException('Le document contient trop de lignes pour cet aperçu.');
                }
                $lines[] = $line;
            }
        }
        if ($lines === []) {
            throw new UnexpectedValueException('Le document Word ne contient aucun texte lisible.');
        }

        return $lines;
    }

    private function elements(array $elements): iterable
    {
        foreach ($elements as $element) {
            if ($element instanceof Table) {
                foreach ($element->getRows() as $row) {
                    $cells = array_map(fn ($cell): array => iterator_to_array($this->elements($cell->getElements()), false), $row->getCells());
                    $populated = array_values(array_filter($cells));
                    if (count($populated) === 1) {
                        yield from $populated[0];
                    } elseif ($populated !== []) {
                        $parts = array_map(fn (array $lines): string => implode(' ', array_column($lines, 'text')), $populated);
                        yield ['text' => implode(' — ', $parts), 'depth' => null, 'heading' => null];
                    }
                }

                continue;
            }

            $depth = $element instanceof ListItem || $element instanceof ListItemRun ? (int) $element->getDepth() : null;
            foreach (preg_split('/\R/u', $this->text($element)) ?: [] as $part) {
                $part = trim(preg_replace('/\h+/u', ' ', $part) ?? '');
                if ($part !== '') {
                    yield ['text' => $part, 'depth' => $depth, 'heading' => $element instanceof Title ? max(1, (int) $element->getDepth()) : null];
                }
            }
        }
    }

    private function text(AbstractElement $element): string
    {
        if ($element instanceof TextBreak) {
            return "\n";
        }
        if (method_exists($element, 'getElements')) {
            return implode('', array_map($this->text(...), $element->getElements()));
        }

        $text = method_exists($element, 'getText') ? $element->getText() : null;

        return $text instanceof AbstractElement ? $this->text($text) : (is_string($text) ? htmlspecialchars_decode($text, ENT_QUOTES) : '');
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
