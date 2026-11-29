<?php

namespace App\Support\Word;

use App\Support\Brand;
use DOMDocument;
use DOMElement;
use DOMNode;
use RuntimeException;
use ZipArchive;

/**
 * Company documents as real Word files (.docx).
 *
 * build() writes a document on the letterhead: logo and contact details in
 * the header, the logo as a faded watermark behind every page, page numbers
 * and the Doc ID in the footer, and a QR code at the end.
 *
 * stamp() adds that QR code and Doc ID to a Word file made elsewhere.
 *
 * A .docx is a zip of XML parts, written here directly so nothing else has to
 * be installed on the server.
 */
final class Letterhead
{
    private const EMU_PER_CM = 360000;

    private const R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    /** @return string the .docx bytes */
    public static function build(string $title, string $html, ?string $recipient = null, ?string $docId = null, ?string $verifyUrl = null, ?string $qrPng = null): string
    {
        $logo = self::logoPng();
        $body = self::para(now()->format('j F Y'), 'right');

        if (filled($recipient)) {
            foreach (preg_split('/\r?\n/', trim($recipient)) as $line) {
                $body .= self::para($line, spacing: 0);
            }
            $body .= self::para('');
        }

        $body .= filled($title) ? self::para($title, style: 'Title') : '';
        $body .= self::fromHtml($html);

        if ($qrPng !== null) {
            $body .= self::qrBlock('rIdQr', $docId, $verifyUrl);
        }

        $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="'.self::W.'" xmlns:r="'.self::R.'"><w:body>'
            .$body
            .'<w:sectPr><w:headerReference w:type="default" r:id="rIdHeader"/><w:footerReference w:type="default" r:id="rIdFooter"/>'
            .'<w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="2650" w:right="1134" w:bottom="1500" w:left="1134" w:header="560" w:footer="480" w:gutter="0"/></w:sectPr>'
            .'</w:body></w:document>';

        $parts = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/>'
                .self::override('document', 'document.main').self::override('styles', 'styles').self::override('numbering', 'numbering').self::override('header1', 'header').self::override('footer1', 'footer').'</Types>',
            '_rels/.rels' => self::rels(['rId1' => ['officeDocument', 'word/document.xml']]),
            'word/document.xml' => $document,
            'word/_rels/document.xml.rels' => self::rels(array_filter([
                'rIdStyles' => ['styles', 'styles.xml'],
                'rIdNumbering' => ['numbering', 'numbering.xml'],
                'rIdHeader' => ['header', 'header1.xml'],
                'rIdFooter' => ['footer', 'footer1.xml'],
                'rIdQr' => $qrPng !== null ? ['image', 'media/qr.png'] : null,
            ])),
            'word/styles.xml' => self::styles(),
            'word/numbering.xml' => self::numbering(),
            'word/header1.xml' => self::header($logo !== null),
            'word/footer1.xml' => self::footer($docId),
        ];

        if ($logo !== null) {
            $parts['word/_rels/header1.xml.rels'] = self::rels(['rIdLogo' => ['image', 'media/logo.png'], 'rIdMark' => ['image', 'media/watermark.png']]);
            $parts['word/media/logo.png'] = $logo;
            $parts['word/media/watermark.png'] = self::fade($logo);
        }

        if ($qrPng !== null) {
            $parts['word/media/qr.png'] = $qrPng;
        }

        return self::zip($parts);
    }

    /** Put the QR code and Doc ID at the end of an existing Word file. */
    public static function stamp(string $docx, string $docId, string $verifyUrl, string $qrPng): string
    {
        $file = tempnam(sys_get_temp_dir(), 'wdg');
        file_put_contents($file, $docx);
        $zip = new ZipArchive;

        try {
            if ($zip->open($file) !== true) {
                throw new RuntimeException('This is not a Word (.docx) file.');
            }

            $size = $zip->statName('word/document.xml')['size'] ?? null;

            // A document's text is never this large; a hostile zip can be.
            if ($size === null || $size > 20 * 1024 * 1024) {
                throw new RuntimeException('This Word file could not be read.');
            }

            $xml = $zip->getFromName('word/document.xml');
            $types = $zip->getFromName('[Content_Types].xml');
            $rels = $zip->getFromName('word/_rels/document.xml.rels')
                ?: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"></Relationships>';

            $prefix = preg_match('/xmlns:(\w+)="'.preg_quote(self::W, '/').'"/', $xml, $m) ? $m[1] : 'w';
            $section = strrpos($xml, '<'.$prefix.':sectPr');
            $end = strrpos($xml, '</'.$prefix.':body>');

            if ($end === false) {
                throw new RuntimeException('This Word file could not be read.');
            }

            // The closing section properties must stay last; one inside a
            // paragraph (an earlier section) is not that one.
            $tail = $section !== false ? substr($xml, $section, $end - $section) : '';
            $at = $section !== false && ! str_contains($tail, '</'.$prefix.':p>') ? $section : $end;

            $zip->addFromString('word/document.xml', substr($xml, 0, $at).self::qrBlock('rIdWdgQr', $docId, $verifyUrl).substr($xml, $at));
            $zip->addFromString('word/media/wdg-qr.png', $qrPng);
            $zip->addFromString('word/_rels/document.xml.rels', str_replace('</Relationships>',
                '<Relationship Id="rIdWdgQr" Type="'.self::R.'/image" Target="media/wdg-qr.png"/></Relationships>', $rels));

            if (! preg_match('/Extension="png"/i', $types)) {
                $zip->addFromString('[Content_Types].xml', preg_replace('/(<Types[^>]*>)/', '$1<Default Extension="png" ContentType="image/png"/>', $types, 1));
            }

            $zip->close();

            return file_get_contents($file);
        } finally {
            @unlink($file);
        }
    }

    // ------------------------------------------------------------- Parts

    private static function header(bool $logo): string
    {
        $contact = collect([
            setting('contact.address_line1'), setting('contact.address_line2'), setting('contact.city'), setting('contact.country'),
        ])->filter()->implode(', ');
        $reach = collect([setting('contact.phone_primary'), setting('contact.email_general')])->filter()->implode('  ·  ');

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:hdr xmlns:w="'.self::W.'" xmlns:r="'.self::R.'">';

        $xml .= '<w:p><w:pPr><w:spacing w:after="0"/><w:jc w:val="center"/></w:pPr>';

        if ($logo) {
            $xml .= '<w:r>'.self::anchored('rIdMark', 13, 8.7, 91).'</w:r><w:r>'.self::inline('rIdLogo', 2.9, 1.95, 92, 'Logo').'</w:r>';
        }

        $xml .= '</w:p>'
            .self::run(setting('company.name', 'WellDone Group Inc.'), bold: true, size: 26, colour: '0B3C91')
            .self::run($contact, size: 16, colour: '555555')
            .self::run($reach, size: 16, colour: '555555', rule: true);

        return $xml.'</w:hdr>';
    }

    private static function footer(?string $docId): string
    {
        $left = collect([setting('company.motto'), $docId ? 'Document ID: '.$docId : null])->filter()->implode('   |   ');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:ftr xmlns:w="'.self::W.'">'
            .'<w:p><w:pPr><w:pBdr><w:top w:val="single" w:sz="6" w:space="6" w:color="D4AF37"/></w:pBdr><w:tabs><w:tab w:val="right" w:pos="9638"/></w:tabs></w:pPr>'
            .'<w:r><w:rPr><w:sz w:val="16"/><w:color w:val="555555"/></w:rPr><w:t xml:space="preserve">'.self::x($left).'</w:t></w:r>'
            .'<w:r><w:rPr><w:sz w:val="16"/></w:rPr><w:tab/><w:t xml:space="preserve">Page </w:t></w:r><w:r><w:rPr><w:sz w:val="16"/></w:rPr><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:rPr><w:sz w:val="16"/></w:rPr><w:instrText xml:space="preserve"> PAGE </w:instrText></w:r><w:r><w:fldChar w:fldCharType="end"/></w:r>'
            .'</w:p></w:ftr>';
    }

    private static function qrBlock(string $rel, ?string $docId, ?string $url): string
    {
        $w = ' xmlns:w="'.self::W.'"';

        return '<w:p'.$w.'><w:pPr><w:keepNext/><w:spacing w:before="480" w:after="60"/></w:pPr><w:r>'.self::inline($rel, 2.6, 2.6, 93, 'Verification code').'</w:r></w:p>'
            .'<w:p'.$w.'><w:pPr><w:spacing w:after="0"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="18"/></w:rPr><w:t>'.self::x('Document ID: '.$docId).'</w:t></w:r></w:p>'
            .'<w:p'.$w.'><w:r><w:rPr><w:sz w:val="16"/><w:color w:val="555555"/></w:rPr><w:t>'.self::x('Scan the code to check this document at '.parse_url((string) $url, PHP_URL_HOST).'.').'</w:t></w:r></w:p>';
    }

    private static function inline(string $rel, float $cmW, float $cmH, int $id, string $name): string
    {
        [$cx, $cy] = [(int) ($cmW * self::EMU_PER_CM), (int) ($cmH * self::EMU_PER_CM)];

        return '<w:drawing><wp:inline xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" distT="0" distB="0" distL="0" distR="0">'
            .'<wp:extent cx="'.$cx.'" cy="'.$cy.'"/><wp:docPr id="'.$id.'" name="'.$name.'" descr="'.$name.'"/>'.self::picture($rel, $cx, $cy, $id, $name).'</wp:inline></w:drawing>';
    }

    /** Centred on the page, behind the text. */
    private static function anchored(string $rel, float $cmW, float $cmH, int $id): string
    {
        [$cx, $cy] = [(int) ($cmW * self::EMU_PER_CM), (int) ($cmH * self::EMU_PER_CM)];

        return '<w:drawing><wp:anchor xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" distT="0" distB="0" distL="0" distR="0" simplePos="0" relativeHeight="0" behindDoc="1" locked="0" layoutInCell="1" allowOverlap="1">'
            .'<wp:simplePos x="0" y="0"/><wp:positionH relativeFrom="page"><wp:align>center</wp:align></wp:positionH><wp:positionV relativeFrom="page"><wp:align>center</wp:align></wp:positionV>'
            .'<wp:extent cx="'.$cx.'" cy="'.$cy.'"/><wp:effectExtent l="0" t="0" r="0" b="0"/><wp:wrapNone/><wp:docPr id="'.$id.'" name="Watermark"/><wp:cNvGraphicFramePr/>'
            .self::picture($rel, $cx, $cy, $id, 'Watermark').'</wp:anchor></w:drawing>';
    }

    private static function picture(string $rel, int $cx, int $cy, int $id, string $name): string
    {
        return '<a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            .'<pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:nvPicPr><pic:cNvPr id="'.$id.'" name="'.$name.'"/><pic:cNvPicPr/></pic:nvPicPr>'
            .'<pic:blipFill><a:blip xmlns:r="'.self::R.'" r:embed="'.$rel.'"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            .'<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.$cx.'" cy="'.$cy.'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic>';
    }

    private static function styles(): string
    {
        $heading = fn (string $id, string $name, int $size) => '<w:style w:type="paragraph" w:styleId="'.$id.'"><w:name w:val="'.$name.'"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:pPr><w:keepNext/><w:spacing w:before="240" w:after="120"/></w:pPr><w:rPr><w:b/><w:color w:val="0B3C91"/><w:sz w:val="'.$size.'"/></w:rPr></w:style>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:styles xmlns:w="'.self::W.'"><w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:cs="Calibri"/><w:sz w:val="22"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="140" w:line="276" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
            .'<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style>'
            .$heading('Title', 'Title', 32).$heading('Heading1', 'heading 1', 28).$heading('Heading2', 'heading 2', 25).$heading('Heading3', 'heading 3', 23).'</w:styles>';
    }

    private static function numbering(): string
    {
        $list = fn (int $id, string $format, string $text) => '<w:abstractNum w:abstractNumId="'.$id.'"><w:lvl w:ilvl="0"><w:start w:val="1"/><w:numFmt w:val="'.$format.'"/><w:lvlText w:val="'.$text.'"/><w:lvlJc w:val="left"/><w:pPr><w:ind w:left="567" w:hanging="283"/></w:pPr></w:lvl></w:abstractNum>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:numbering xmlns:w="'.self::W.'">'.$list(1, 'bullet', '•').$list(2, 'decimal', '%1.')
            .'<w:num w:numId="1"><w:abstractNumId w:val="1"/></w:num><w:num w:numId="2"><w:abstractNumId w:val="2"/></w:num></w:numbering>';
    }

    // -------------------------------------------------------- Text and HTML

    private static function para(string $text, ?string $align = null, ?string $style = null, ?int $spacing = null): string
    {
        return '<w:p><w:pPr>'.($style ? '<w:pStyle w:val="'.$style.'"/>' : '').($spacing !== null ? '<w:spacing w:after="'.$spacing.'"/>' : '').($align ? '<w:jc w:val="'.$align.'"/>' : '').'</w:pPr>'
            .'<w:r><w:t xml:space="preserve">'.self::x($text).'</w:t></w:r></w:p>';
    }

    private static function run(string $text, bool $bold = false, int $size = 22, string $colour = '000000', bool $rule = false): string
    {
        return '<w:p><w:pPr>'.($rule ? '<w:pBdr><w:bottom w:val="single" w:sz="10" w:space="6" w:color="D4AF37"/></w:pBdr>' : '').'<w:spacing w:after="0"/><w:jc w:val="center"/></w:pPr><w:r><w:rPr>'.($bold ? '<w:b/>' : '').'<w:color w:val="'.$colour.'"/><w:sz w:val="'.$size.'"/></w:rPr><w:t xml:space="preserve">'.self::x($text).'</w:t></w:r></w:p>';
    }

    private static function fromHtml(string $html): string
    {
        if (blank(strip_tags($html))) {
            return '';
        }

        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $out = '';
        $loose = '';
        $flush = function (string $properties = '') use (&$out, &$loose): void {
            if ($loose !== '') {
                $out .= '<w:p><w:pPr>'.$properties.'</w:pPr>'.$loose.'</w:p>';
                $loose = '';
            }
        };

        $walk = function (DOMNode $node) use (&$walk, &$out, &$loose, $flush): void {
            foreach ($node->childNodes as $child) {
                $tag = $child instanceof DOMElement ? strtolower($child->tagName) : '';

                if (in_array($tag, ['p', 'div', 'blockquote', 'section'], true)) {
                    $flush();
                    $walk($child);
                    $flush($tag === 'blockquote' ? '<w:ind w:left="567"/>' : '');
                } elseif (in_array($tag, ['h1', 'h2', 'h3', 'h4'], true)) {
                    $flush();
                    $loose = self::runs($child);
                    $flush('<w:pStyle w:val="Heading'.min(3, (int) $tag[1]).'"/>');
                } elseif (in_array($tag, ['ul', 'ol'], true)) {
                    $flush();
                    foreach ($child->childNodes as $item) {
                        if ($item instanceof DOMElement && strtolower($item->tagName) === 'li') {
                            $loose = self::runs($item);
                            $flush('<w:numPr><w:ilvl w:val="0"/><w:numId w:val="'.($tag === 'ul' ? 1 : 2).'"/></w:numPr>');
                        }
                    }
                } elseif ($tag === 'body' || $tag === 'html') {
                    $walk($child);
                } else {
                    $loose .= self::runs($child, true);
                }
            }
        };

        $walk($dom);
        $flush();

        return $out;
    }

    /** @param array<int, string> $marks */
    private static function runs(DOMNode $node, bool $self = false, array $marks = []): string
    {
        if ($node instanceof DOMElement) {
            $tag = strtolower($node->tagName);

            if ($tag === 'br') {
                return '<w:r><w:br/></w:r>';
            }

            $mark = ['strong' => '<w:b/>', 'b' => '<w:b/>', 'em' => '<w:i/>', 'i' => '<w:i/>', 'u' => '<w:u w:val="single"/>', 'del' => '<w:strike/>', 'a' => '<w:u w:val="single"/>'][$tag] ?? null;

            if ($mark) {
                $marks[] = $mark;
            }
        } elseif ($node->nodeType === XML_TEXT_NODE) {
            $text = preg_replace('/\s+/u', ' ', $node->textContent);

            return $text === '' || ($self && trim($text) === '' && $marks === [])
                ? ''
                : '<w:r><w:rPr>'.self::ordered($marks).'</w:rPr><w:t xml:space="preserve">'.self::x($text).'</w:t></w:r>';
        } else {
            return '';
        }

        $out = '';

        foreach ($node->childNodes as $child) {
            $out .= self::runs($child, false, $marks);
        }

        return $out;
    }

    /** Word requires run properties in a fixed order. @param array<int, string> $marks */
    private static function ordered(array $marks): string
    {
        return implode('', array_intersect(['<w:b/>', '<w:i/>', '<w:strike/>', '<w:u w:val="single"/>'], $marks));
    }

    private static function x(?string $text): string
    {
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $text);

        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    // ---------------------------------------------------- Images and zip

    private static function logoPng(): ?string
    {
        $path = Brand::logoPath();
        $image = $path && is_file($path) ? @imagecreatefromstring((string) file_get_contents($path)) : false;

        if (! $image) {
            return null;
        }

        // Plenty for print at this size, and small enough to email to a list.
        return self::png(imagesx($image) > 480 ? imagescale($image, 480) : $image);
    }

    /** The logo at about a tenth of its strength, on white. */
    private static function fade(string $png): string
    {
        $source = imagecreatefromstring($png);
        [$w, $h] = [imagesx($source), imagesy($source)];
        $page = imagecreatetruecolor($w, $h);
        imagefill($page, 0, 0, imagecolorallocate($page, 255, 255, 255));
        $flat = imagecreatetruecolor($w, $h);
        imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
        imagecopy($flat, $source, 0, 0, 0, 0, $w, $h);
        imagecopymerge($page, $flat, 0, 0, 0, 0, $w, $h, 12);

        return self::png($page);
    }

    private static function png(\GdImage $image): string
    {
        imagesavealpha($image, true);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private static function override(string $part, string $type): string
    {
        return '<Override PartName="/word/'.$part.'.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.'.$type.'+xml"/>';
    }

    /** @param array<string, array{0: string, 1: string}> $items */
    private static function rels(array $items): string
    {
        $out = '';

        foreach ($items as $id => [$type, $target]) {
            $out .= '<Relationship Id="'.$id.'" Type="'.self::R.'/'.$type.'" Target="'.$target.'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$out.'</Relationships>';
    }

    /** @param array<string, string> $parts */
    private static function zip(array $parts): string
    {
        $file = tempnam(sys_get_temp_dir(), 'wdg');
        $zip = new ZipArchive;
        $zip->open($file, ZipArchive::OVERWRITE);

        foreach ($parts as $name => $content) {
            $zip->addFromString($name, $content);
        }

        $zip->close();
        $bytes = file_get_contents($file);
        @unlink($file);

        return $bytes;
    }
}
