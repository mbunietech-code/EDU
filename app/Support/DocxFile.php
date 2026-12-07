<?php

namespace App\Support;

use ZipArchive;

/** Checks that bytes really are a Word document, and makes an empty one. Nothing here trusts a file name or a mime type. */
class DocxFile
{
    /** A .docx is a zip with [Content_Types].xml and word/document.xml. */
    public static function isDocx(string $bytes): bool
    {
        if (strlen($bytes) < 100 || ! str_starts_with($bytes, "PK\x03\x04")) {
            return false;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'dx');
        file_put_contents($tmp, $bytes);
        try {
            $zip = new ZipArchive;
            if ($zip->open($tmp) !== true) {
                return false;
            }
            $ok = $zip->locateName('[Content_Types].xml') !== false && $zip->locateName('word/document.xml') !== false;
            $zip->close();

            return $ok;
        } finally {
            @unlink($tmp);
        }
    }

    /** The smallest valid empty document. */
    public static function blank(): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'dx');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p/><w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1440" w:right="1440" w:bottom="1440" w:left="1440" w:header="708" w:footer="708" w:gutter="0"/></w:sectPr></w:body></w:document>');
        $zip->close();
        $bytes = file_get_contents($tmp);
        @unlink($tmp);

        return $bytes;
    }
}
