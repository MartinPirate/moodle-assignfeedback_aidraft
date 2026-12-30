<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace assignfeedback_aidraft\local;

use stored_file;

/**
 * Pulls plain text out of submitted files.
 *
 * Supported: .docx (Office Open XML, read with ZipArchive, no external tools) and plain text
 * (.txt / .md). PDF is intentionally not supported: core ships no PDF text parser and shelling out
 * to pdftotext is not something a plugin should assume on shared hosting.
 *
 * @package    assignfeedback_aidraft
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class text_extractor {
    /** @var int Skip files larger than this (bytes). */
    public const MAX_FILE_BYTES = 10 * 1024 * 1024;

    /** @var int Do not inflate more than this from document.xml (zip-bomb guard). */
    public const MAX_XML_BYTES = 5 * 1024 * 1024;

    /**
     * Can this file be read?
     *
     * @param string $filename
     * @return bool
     */
    public static function supports(string $filename): bool {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        return in_array($ext, ['docx', 'txt', 'md'], true);
    }

    /**
     * Extract text from a stored file. Returns '' when the file cannot be read.
     *
     * @param stored_file $file
     * @return string
     */
    public function extract(stored_file $file): string {
        if (!self::supports($file->get_filename()) || $file->get_filesize() > self::MAX_FILE_BYTES) {
            return '';
        }
        $ext = strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
        if ($ext === 'docx') {
            $path = $file->copy_content_to_temp('assignfeedback_aidraft');
            if (!$path) {
                return '';
            }
            try {
                return $this->extract_docx($path);
            } finally {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
        return clean_param($file->get_content(), PARAM_RAW);
    }

    /**
     * Extract the body text of a .docx file.
     *
     * @param string $path Local path.
     * @return string
     */
    public function extract_docx(string $path): string {
        if (!class_exists(\ZipArchive::class)) {
            debugging('ZipArchive is not available; cannot read .docx submissions.', DEBUG_DEVELOPER);
            return '';
        }
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return '';
        }
        try {
            $stat = $zip->statName('word/document.xml');
            if ($stat === false || $stat['size'] > self::MAX_XML_BYTES) {
                return '';
            }
            $xml = $zip->getFromName('word/document.xml');
        } finally {
            $zip->close();
        }
        if ($xml === false || $xml === '') {
            return '';
        }
        // Paragraphs and line breaks become newlines; tabs become tabs; everything else is markup.
        $xml = preg_replace('#</w:p>#', "\n", $xml);
        $xml = preg_replace('#<w:(?:br|cr)\b[^>]*/>#', "\n", $xml);
        $xml = preg_replace('#<w:tab\b[^>]*/>#', "\t", $xml);
        $text = html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }
}
