<?php

namespace App\Services;

use ZipArchive;

/** Ekstrak teks dari PDF, DOCX, TXT untuk konteks AI. */
class DocumentText
{
    public static function extract(string $path, string $ext): string
    {
        try {
            $text = match (strtolower($ext)) {
                'txt' => file_get_contents($path) ?: '',
                'docx' => self::docx($path),
                'pdf' => self::pdf($path),
                default => '',
            };
        } catch (\Throwable $e) {
            return '';
        }
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        $text = preg_replace("/[ \t]+/u", ' ', $text);
        $text = preg_replace("/\n{3,}/u", "\n\n", $text);
        return trim($text);
    }

    private static function docx(string $path): string
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            return '';
        }
        $xml = $zip->getFromName('word/document.xml') ?: '';
        $zip->close();
        $xml = preg_replace('#</w:p>#', "\n", $xml);
        $xml = preg_replace('#<w:tab/>#', "\t", $xml);
        $xml = preg_replace('#<w:br[^>]*/>#', "\n", $xml);
        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private static function pdf(string $path): string
    {
        $parser = new \Smalot\PdfParser\Parser();
        return $parser->parseFile($path)->getText();
    }
}
