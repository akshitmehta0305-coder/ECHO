<?php
/** Shared, authenticated processing for ECHO's file tools. */
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/process.php';
require_login();

const ECHO_TOOL_MAX_BYTES = 15728640;
const ECHO_TOOL_MAX_FILES = 10;

function echo_tool_json(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function echo_tool_fail(string $message, int $status = 400): never
{
    echo_tool_json($status, ['ok' => false, 'error' => $message]);
}

function echo_tool_temp_dir(): string
{
    $dir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'echo-file-tools-' . hash('sha256', session_id());
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('The private temporary folder could not be created.');
    }
    @chmod($dir, 0700);
    // Remove expired files for this session only.
    foreach (glob($dir . DIRECTORY_SEPARATOR . '*') ?: [] as $old) {
        if (is_file($old) && filemtime($old) < time() - 3600) @unlink($old);
    }
    return $dir;
}

function echo_tool_safe_name(string $name, string $fallback = 'converted-file'): string
{
    $name = basename(str_replace('\\', '/', $name));
    $name = preg_replace('/[^\pL\pN._ -]+/u', '_', $name) ?? '';
    $name = trim($name, " .\t\n\r\0\x0B");
    if ($name === '' || $name === '.' || $name === '..') $name = $fallback;
    return mb_substr($name, 0, 180, 'UTF-8');
}

function echo_tool_uploaded(array $file, array $allowed): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
        throw new RuntimeException('Choose a file that uploaded successfully.');
    }
    $size = (int)($file['size'] ?? 0);
    if ($size < 1 || $size > ECHO_TOOL_MAX_BYTES) throw new RuntimeException('Each input file must be between 1 byte and 15 MB.');
    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!isset($allowed[$ext])) throw new RuntimeException('That file extension is not supported for this operation.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $path = $file['tmp_name'];
    if (in_array($ext, ['jpg','jpeg','png','webp'], true)) {
        $image = @getimagesize($path);
        $expected = ['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'][$ext];
        if (!$image || ($image['mime'] ?? '') !== $expected || (int)$image[0] * (int)$image[1] > 20000000) throw new RuntimeException('The image is invalid or exceeds 20 megapixels.');
        $mime = $expected;
    } elseif ($ext === 'pdf') {
        $head = file_get_contents($path, false, null, 0, 5);
        if ($head !== '%PDF-' || $mime !== 'application/pdf') throw new RuntimeException('The uploaded file is not a valid PDF.');
    } elseif (in_array($ext, ['docx','xlsx','pptx'], true)) {
        if (!class_exists(ZipArchive::class)) throw new RuntimeException('Office conversion requires PHP ZIP support (ZipArchive). Enable the ZIP extension for Apache PHP and restart Apache.');
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) throw new RuntimeException('This is not a readable OOXML ZIP package. It may be password-protected, damaged, or a legacy Office file saved with the wrong extension. Open it in Office and save a fresh copy as the selected format.');
        $required = ['docx'=>'word/document.xml','xlsx'=>'xl/workbook.xml','pptx'=>'ppt/presentation.xml'][$ext];
        $valid = $zip->locateName('[Content_Types].xml') !== false && $zip->locateName($required) !== false;
        $zip->close();
        if (!$valid) throw new RuntimeException('The file contents do not match the selected Office format.');
    } elseif (in_array($ext, ['doc','xls','ppt'], true)) {
        $head = file_get_contents($path, false, null, 0, 8);
        if ($head !== "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") throw new RuntimeException('The file is not a valid legacy Microsoft Office document.');
    } elseif (in_array($ext, ['odt','ods','odp'], true)) {
        if (!class_exists(ZipArchive::class)) throw new RuntimeException('OpenDocument conversion requires PHP ZIP support (ZipArchive). Enable the ZIP extension for Apache and restart Apache.');
        $zip = new ZipArchive(); if ($zip->open($path) !== true) throw new RuntimeException('The OpenDocument package is damaged.');
        $expected=['odt'=>'application/vnd.oasis.opendocument.text','ods'=>'application/vnd.oasis.opendocument.spreadsheet','odp'=>'application/vnd.oasis.opendocument.presentation'][$ext];
        $stream=$zip->getStream('mimetype'); $actual=$stream ? trim(stream_get_contents($stream)) : ''; if($stream)fclose($stream); $zip->close();
        if($actual!==$expected) throw new RuntimeException('The file contents do not match the selected OpenDocument format.');
    } elseif ($ext === 'rtf') {
        $head=file_get_contents($path,false,null,0,16); if($head===false || !str_starts_with(ltrim($head),'{\\rtf')) throw new RuntimeException('The file contents are not RTF.');
    } elseif ($ext === 'csv' && !in_array($mime, ['text/plain','text/csv','application/csv','application/vnd.ms-excel'], true)) {
        throw new RuntimeException('The uploaded CSV contents are not recognized as text.');
    } elseif ($ext === 'txt' && !in_array($mime, ['text/plain','application/octet-stream'], true)) {
        throw new RuntimeException('The uploaded file is not plain text.');
    }
    if (in_array($ext,['txt','csv'],true)) { $sample=file_get_contents($path,false,null,0,4096); if($sample===false || str_contains($sample,"\0")) throw new RuntimeException('Text and CSV inputs cannot contain binary data.'); }
    return ['path'=>$path, 'ext'=>$ext, 'mime'=>$mime, 'name'=>echo_tool_safe_name((string)$file['name']) , 'size'=>$size];
}

function echo_tool_jpeg(array $image, string $dest, int $quality): void
{
    $src = match ($image['ext']) {
        'jpg','jpeg' => @imagecreatefromjpeg($image['path']),
        'png' => @imagecreatefrompng($image['path']),
        'webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($image['path']) : false,
        default => false
    };
    if (!$src) throw new RuntimeException('PHP GD could not decode one of the images.');
    if ($image['ext'] === 'jpg' || $image['ext'] === 'jpeg') {
        if (function_exists('exif_read_data')) {
            $exif = @exif_read_data($image['path']); $orientation = (int)($exif['Orientation'] ?? 1);
            $angle = match ($orientation) { 3=>180, 6=>-90, 8=>90, default=>0 };
            if ($angle !== 0) { $rotated = imagerotate($src, $angle, 0); if ($rotated) { imagedestroy($src); $src=$rotated; } }
            if (in_array($orientation,[2,4,5,7],true)) { imageflip($src, in_array($orientation,[2,5],true)?IMG_FLIP_HORIZONTAL:IMG_FLIP_VERTICAL); }
        }
    }
    $w = imagesx($src); $h = imagesy($src);
    $rgb = imagecreatetruecolor($w, $h);
    $white = imagecolorallocate($rgb, 255, 255, 255);
    imagefill($rgb, 0, 0, $white);
    imagecopy($rgb, $src, 0, 0, 0, 0, $w, $h);
    imagedestroy($src);
    if (!imagejpeg($rgb, $dest, max(10, min(95, $quality)))) { imagedestroy($rgb); throw new RuntimeException('GD could not encode the image.'); }
    imagedestroy($rgb);
    if (!is_file($dest) || filesize($dest) < 4 || file_get_contents($dest, false, null, 0, 2) !== "\xFF\xD8") throw new RuntimeException('Image output validation failed.');
}

function echo_tool_images_pdf(array $files, string $out, int $quality): void
{
    if (!$files || count($files) > 10) throw new RuntimeException('Select between 1 and 10 images.');
    $objects = [];
    $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $pageRefs = [];
    $next = 3;
    foreach ($files as $i => $file) {
        $jpegPath = $out . '.page' . $i . '.jpg';
        echo_tool_jpeg($file, $jpegPath, $quality);
        $jpeg = file_get_contents($jpegPath);
        $info = getimagesize($jpegPath);
        @unlink($jpegPath);
        if (!$jpeg || !$info) throw new RuntimeException('Could not validate converted image data.');
        $iw = (int)$info[0]; $ih = (int)$info[1];
        $pageObj = $next++; $imgObj = $next++; $contentObj = $next++;
        $pageRefs[] = $pageObj . ' 0 R';
        $objects[$pageObj] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /XObject << /Im0 ' . $imgObj . ' 0 R >> >> /Contents ' . $contentObj . ' 0 R >>';
        $objects[$imgObj] = "<< /Type /XObject /Subtype /Image /Width $iw /Height $ih /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($jpeg) . ">>\nstream\n" . $jpeg . "\nendstream";
        $scale = min(555 / $iw, 801 / $ih);
        $w = round($iw * $scale, 3); $h = round($ih * $scale, 3);
        $x = round((595.28 - $w) / 2, 3); $y = round((841.89 - $h) / 2, 3);
        $content = "q\n$w 0 0 $h $x $y cm\n/Im0 Do\nQ\n";
        $objects[$contentObj] = '<< /Length ' . strlen($content) . ">>\nstream\n" . $content . 'endstream';
    }
    $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $pageRefs) . '] /Count ' . count($files) . ' >>';
    ksort($objects);
    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $offsets = [0];
    foreach ($objects as $number => $body) { $offsets[$number] = strlen($pdf); $pdf .= "$number 0 obj\n$body\nendobj\n"; }
    $xref = strlen($pdf); $count = max(array_keys($objects)) + 1;
    $pdf .= "xref\n0 $count\n0000000000 65535 f \n";
    for ($i=1; $i<$count; $i++) $pdf .= sprintf('%010d 00000 n ', $offsets[$i] ?? 0) . "\n";
    $pdf .= "trailer\n<< /Size $count /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    if (file_put_contents($out, $pdf, LOCK_EX) !== strlen($pdf) || filesize($out) < 100 || file_get_contents($out, false, null, 0, 5) !== '%PDF-') throw new RuntimeException('PDF output could not be validated.');
}

function echo_tool_libreoffice(): ?string
{
    $configured = getenv('ECHO_LIBREOFFICE_PATH');
    $portable = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'private-tools' . DIRECTORY_SEPARATOR . 'LibreOfficePortable' . DIRECTORY_SEPARATOR . 'App' . DIRECTORY_SEPARATOR . 'libreoffice' . DIRECTORY_SEPARATOR . 'program' . DIRECTORY_SEPARATOR . (PHP_OS_FAMILY === 'Windows' ? 'soffice.com' : 'soffice.exe');
    $candidates = array_filter([$configured, $portable, 'C:\\Program Files\\LibreOffice\\program\\soffice.exe', 'C:\\Program Files (x86)\\LibreOffice\\program\\soffice.exe']);
    foreach ($candidates as $candidate) {
        if (!is_file($candidate)) continue;
        // On Windows, .com is LibreOffice's console launcher; it reliably waits for
        // headless conversions and returns their exit code to proc_open().
        if (PHP_OS_FAMILY === 'Windows' && strtolower(pathinfo($candidate, PATHINFO_EXTENSION)) === 'exe') {
            $console = substr($candidate, 0, -4) . '.com';
            if (is_file($console)) return $console;
        }
        return $candidate;
    }
    if (PHP_OS_FAMILY === 'Windows') {
        $pipes=[]; $proc=@proc_open(['where.exe','soffice.exe'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
        if(is_resource($proc)){fclose($pipes[0]);$found=trim((string)stream_get_contents($pipes[1]));fclose($pipes[1]);fclose($pipes[2]);proc_close($proc);$candidate=strtok($found,"\r\n");if($candidate&&is_file($candidate))return $candidate;}
    }
    return null;
}

/** Find a console Ghostscript executable without invoking a command shell. */
function echo_tool_ghostscript(): ?string
{
    $configured = getenv('ECHO_GHOSTSCRIPT_PATH');
    $local = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'private-tools' . DIRECTORY_SEPARATOR . 'Ghostscript' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . (PHP_OS_FAMILY === 'Windows' ? 'gswin64c.exe' : 'gs');
    $candidates = array_filter([$configured, $local]);
    if (PHP_OS_FAMILY === 'Windows') {
        foreach (['C:\\Program Files\\gs', 'C:\\Program Files (x86)\\gs'] as $root) {
            foreach (glob($root . DIRECTORY_SEPARATOR . 'gs*' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'gswin64c.exe') ?: [] as $candidate) $candidates[] = $candidate;
            foreach (glob($root . DIRECTORY_SEPARATOR . 'gs*' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'gswin32c.exe') ?: [] as $candidate) $candidates[] = $candidate;
        }
        $names = ['gswin64c.exe', 'gswin32c.exe'];
    } else {
        $names = ['gs'];
    }
    foreach (explode(PATH_SEPARATOR, (string)getenv('PATH')) as $pathDir) {
        if ($pathDir === '') continue;
        foreach ($names as $name) $candidates[] = rtrim($pathDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $name;
    }
    foreach ($candidates as $candidate) if (is_file($candidate)) return $candidate;
    return null;
}

function echo_tool_run_ghostscript(array $file, string $outDir, string $work, string $preset): string
{
    $exe = echo_tool_ghostscript();
    if (!$exe) throw new RuntimeException('PDF compression is unavailable because Ghostscript was not found. Install Ghostscript and set ECHO_GHOSTSCRIPT_PATH to its console executable (gswin64c.exe on Windows), then restart Apache.');
    $settings = ['smaller'=>'/ebook', 'balanced'=>'/printer', 'quality'=>'/prepress'];
    if (!isset($settings[$preset])) throw new RuntimeException('Choose a valid PDF compression preset.');
    $output = $work . '-compressed.pdf';
    $run = static function(array $args, string $cwd): array {
        $result = echo_run_process($args, $cwd, 120, 1048576);
        return [$result['code'], trim($result['stderr'] . ' ' . $result['stdout'])];
    };
    [$code,$detail]=$run([$exe,'-dSAFER','-dBATCH','-dNOPAUSE','-sOutputFile='.$output,'-sDEVICE=pdfwrite','-dCompatibilityLevel=1.7','-dPDFSETTINGS='.$settings[$preset],$file['path']],$outDir);
    if($code!==0 || !is_file($output) || filesize($output)<100) throw new RuntimeException('Ghostscript could not compress this PDF. It may be encrypted, damaged, or unsupported. '.mb_substr($detail,0,240));
    if(file_get_contents($output,false,null,0,5)!=='%PDF-' || !str_contains((string)file_get_contents($output),'%%EOF')) throw new RuntimeException('The compressed output failed PDF validation.');
    // Re-open the result through Ghostscript before making it available.
    [$checkCode,$checkDetail]=$run([$exe,'-dSAFER','-dBATCH','-dNOPAUSE','-sDEVICE=nullpage',$output],$outDir);
    if($checkCode!==0) throw new RuntimeException('The compressed PDF did not pass validation. '.mb_substr($checkDetail,0,240));
    return $output;
}

function echo_tool_validate_generated(string $path,string $ext): void
{
    if (!is_file($path) || filesize($path)<1) throw new RuntimeException('The conversion engine produced an empty output.');
    if ($ext==='pdf') {
        $size = filesize($path);
        $handle = @fopen($path, 'rb');
        if ($handle === false) throw new RuntimeException('The PDF output could not be read for validation.');
        $header = fread($handle, 5);
        if ($size > 4096) fseek($handle, -4096, SEEK_END);
        $tail = stream_get_contents($handle);
        fclose($handle);
        if ($header !== '%PDF-' || !is_string($tail) || !str_contains($tail, '%%EOF')) throw new RuntimeException('The output is not a complete, valid PDF file.');
        return;
    }
    $ooxml=['docx'=>'word/document.xml','xlsx'=>'xl/workbook.xml','pptx'=>'ppt/presentation.xml'];
    if(isset($ooxml[$ext])){$z=new ZipArchive();if($z->open($path)!==true)throw new RuntimeException('The output Office package is damaged.');$ok=$z->locateName('[Content_Types].xml')!==false&&$z->locateName($ooxml[$ext])!==false;$z->close();if(!$ok)throw new RuntimeException('The output package does not match the selected Office format.');return;}
    $odf=['odt'=>'application/vnd.oasis.opendocument.text','ods'=>'application/vnd.oasis.opendocument.spreadsheet','odp'=>'application/vnd.oasis.opendocument.presentation'];
    if(isset($odf[$ext])){$z=new ZipArchive();if($z->open($path)!==true)throw new RuntimeException('The output OpenDocument package is damaged.');$s=$z->getStream('mimetype');$m=$s?trim(stream_get_contents($s)):'';if($s)fclose($s);$z->close();if($m!==$odf[$ext])throw new RuntimeException('The output package does not match the selected OpenDocument format.');return;}
    if(in_array($ext,['txt','csv','rtf','html'],true)){ $sample=file_get_contents($path,false,null,0,4096);if($sample===false||str_contains($sample,"\0")||($ext==='rtf'&&!str_starts_with(ltrim($sample),'{\\rtf')))throw new RuntimeException('The conversion output failed content validation.'); }
}

/** Count page objects in a generated PDF using bounded-memory streaming. */
function echo_tool_pdf_page_count(string $path): int
{
    $handle = @fopen($path, 'rb');
    if ($handle === false) return 0;
    $count = 0; $carry = '';
    while (!feof($handle)) {
        $chunk = fread($handle, 65536);
        if ($chunk === false || $chunk === '') break;
        $carryLength = strlen($carry);
        $buffer = $carry . $chunk;
        if (preg_match_all('~/Type\s*/Page\b~', $buffer, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as [$token, $offset]) {
                if ($offset + strlen($token) > $carryLength) $count++;
            }
        }
        $carry = substr($buffer, -64);
    }
    fclose($handle);
    return $count;
}

/** Render one PDF page for ECHO's scrollable Office-preview viewer. */
function echo_tool_render_pdf_page(string $pdfPath, int $page, string $cacheDirectory, string $cacheKey): string
{
    if ($page < 1) throw new RuntimeException('Choose a valid preview page.');
    $output = $cacheDirectory . DIRECTORY_SEPARATOR . 'preview-' . $cacheKey . '-page-' . $page . '.png';
    $validPng = static function (string $path): bool {
        if (!is_file($path)) return false;
        $size = filesize($path);
        if ($size === false || $size < 100 || $size > 40000000) return false;
        return file_get_contents($path, false, null, 0, 8) === "\x89PNG\r\n\x1a\n";
    };
    if ($validPng($output)) return $output;
    if (is_file($output)) @unlink($output);
    $exe = echo_tool_ghostscript();
    if (!$exe) throw new RuntimeException('The image preview renderer is unavailable.');
    $temporary = $output . '.' . bin2hex(random_bytes(5)) . '.tmp.png';
    $result = echo_run_process([
        $exe, '-dSAFER', '-dBATCH', '-dNOPAUSE', '-dQUIET', '-sDEVICE=png16m',
        '-r96', '-dTextAlphaBits=4', '-dGraphicsAlphaBits=4',
        '-dFirstPage=' . $page, '-dLastPage=' . $page, '-sOutputFile=' . $temporary, $pdfPath,
    ], $cacheDirectory, 120, 4096);
    if ($result['code'] !== 0 || !$validPng($temporary)) {
        @unlink($temporary);
        throw new RuntimeException('The selected preview page could not be rendered.');
    }
    if (!@rename($temporary, $output)) {
        @unlink($temporary);
        if (!$validPng($output)) throw new RuntimeException('The rendered preview page could not be cached.');
    }
    return $output;
}

/** Expand a temporary PPTX copy's slide canvas to include shapes placed beyond the original slide edges. */
function echo_tool_expand_pptx_preview_canvas(string $sourcePath, string $workDirectory): string
{
    if (!class_exists('ZipArchive') || !class_exists('DOMDocument')) return $sourcePath;
    $ppt = 'http://schemas.openxmlformats.org/presentationml/2006/main';
    $drawing = 'http://schemas.openxmlformats.org/drawingml/2006/main';
    $sourceZip = new ZipArchive();
    if ($sourceZip->open($sourcePath) !== true) return $sourcePath;

    $slideNames = [];
    $minX = 0.0; $minY = 0.0; $maxX = 0.0; $maxY = 0.0;
    $presentationXml = $sourceZip->getFromName('ppt/presentation.xml');
    if (!is_string($presentationXml)) { $sourceZip->close(); return $sourcePath; }
    $previousErrors = libxml_use_internal_errors(true);
    $presentation = new DOMDocument();
    $presentationLoaded = $presentation->loadXML($presentationXml, LIBXML_NONET | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($previousErrors);
    if (!$presentationLoaded) { $sourceZip->close(); return $sourcePath; }
    $sizes = $presentation->getElementsByTagNameNS($ppt, 'sldSz');
    $slideSize = $sizes->item(0);
    $oldWidth = $slideSize instanceof DOMElement ? (int)$slideSize->getAttribute('cx') : 0;
    $oldHeight = $slideSize instanceof DOMElement ? (int)$slideSize->getAttribute('cy') : 0;
    if (!$slideSize instanceof DOMElement || $oldWidth < 1 || $oldHeight < 1) { $sourceZip->close(); return $sourcePath; }
    $maxX = (float)$oldWidth; $maxY = (float)$oldHeight;

    $shapeTransform = static function (DOMElement $shape) use ($drawing): ?array {
        $shapeContainerName = match ($shape->localName) {
            'grpSp' => 'grpSpPr',
            'graphicFrame' => null,
            default => 'spPr',
        };
        $container = $shape;
        if ($shapeContainerName !== null) {
            $container = null;
            foreach ($shape->childNodes as $child) {
                if ($child instanceof DOMElement && $child->localName === $shapeContainerName) { $container = $child; break; }
            }
            if (!$container instanceof DOMElement) return null;
        }
        $transform = null;
        foreach ($container->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === 'xfrm' && $child->namespaceURI === $drawing) { $transform = $child; break; }
        }
        if (!$transform instanceof DOMElement) return null;
        $off = null; $ext = null;
        foreach ($transform->childNodes as $child) {
            if (!$child instanceof DOMElement) continue;
            if ($child->localName === 'off' && $child->namespaceURI === $drawing) $off = $child;
            if ($child->localName === 'ext' && $child->namespaceURI === $drawing) $ext = $child;
        }
        if (!$off instanceof DOMElement || !$ext instanceof DOMElement) return null;
        foreach ([$off->getAttribute('x'), $off->getAttribute('y'), $ext->getAttribute('cx'), $ext->getAttribute('cy')] as $value) {
            if ($value === '' || !preg_match('/^-?\d+$/', $value)) return null;
        }
        $x = (int)$off->getAttribute('x'); $y = (int)$off->getAttribute('y');
        $width = max(0, (int)$ext->getAttribute('cx')); $height = max(0, (int)$ext->getAttribute('cy'));
        $rotation = (int)$transform->getAttribute('rot');
        $radians = deg2rad($rotation / 60000);
        $boundWidth = abs(cos($radians) * $width) + abs(sin($radians) * $height);
        $boundHeight = abs(sin($radians) * $width) + abs(cos($radians) * $height);
        return ['off'=>$off, 'ext'=>$ext, 'left'=>$x + ($width - $boundWidth) / 2, 'top'=>$y + ($height - $boundHeight) / 2, 'right'=>$x + ($width + $boundWidth) / 2, 'bottom'=>$y + ($height + $boundHeight) / 2];
    };

    // Some PDF-to-PPTX converters put a whole source page into one text box,
    // while leaving the text box at the original slide height. LibreOffice
    // clips that overflow even when the slide canvas is expanded. Estimate the
    // complete text height so both the temporary shape and canvas can grow.
    $fitTextHeight = static function (DOMElement $shape, int $shapeWidth) use ($ppt, $drawing): ?int {
        $textBody = null;
        foreach ($shape->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === 'txBody' && $child->namespaceURI === $ppt) { $textBody = $child; break; }
        }
        if (!$textBody instanceof DOMElement) return null;
        $bodyPr = null;
        foreach ($textBody->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === 'bodyPr' && $child->namespaceURI === $drawing) { $bodyPr = $child; break; }
        }
        $leftInset = max(0, (int)($bodyPr?->getAttribute('lIns') ?: 91440));
        $rightInset = max(0, (int)($bodyPr?->getAttribute('rIns') ?: 91440));
        $topInset = max(0, (int)($bodyPr?->getAttribute('tIns') ?: 45720));
        $bottomInset = max(0, (int)($bodyPr?->getAttribute('bIns') ?: 45720));
        $availablePoints = max(1.0, ($shapeWidth - $leftInset - $rightInset) / 12700.0);
        $paragraphs = [];
        foreach ($textBody->getElementsByTagNameNS($drawing, 'p') as $paragraph) $paragraphs[] = $paragraph;
        if (!$paragraphs) return null;

        $fontPoints = 18.0;
        foreach (['rPr','defRPr','endParaRPr'] as $fontNodeName) {
            foreach ($textBody->getElementsByTagNameNS($drawing, $fontNodeName) as $fontNode) {
                $size = (int)$fontNode->getAttribute('sz');
                if ($size > 0) $fontPoints = max($fontPoints, min(96.0, $size / 100.0));
            }
        }
        $charactersPerLine = max(1, (int)floor($availablePoints / ($fontPoints * 0.52)));
        $totalLines = 0;
        $spacingPoints = 0.0;
        foreach ($paragraphs as $paragraph) {
            $characters = 0;
            foreach ($paragraph->getElementsByTagNameNS($drawing, 't') as $textNode) $characters += strlen((string)$textNode->textContent);
            $explicitBreaks = $paragraph->getElementsByTagNameNS($drawing, 'br')->length;
            $totalLines += max(1, (int)ceil($characters / $charactersPerLine)) + $explicitBreaks;
            foreach ($paragraph->getElementsByTagNameNS($drawing, 'spcAft') as $after) {
                foreach ($after->childNodes as $spacing) {
                    if ($spacing instanceof DOMElement && $spacing->localName === 'spcPts') $spacingPoints += min(96.0, max(0.0, (int)$spacing->getAttribute('val') / 100.0));
                    elseif ($spacing instanceof DOMElement && $spacing->localName === 'spcPct') $spacingPoints += $fontPoints * min(2.0, max(0.0, (int)$spacing->getAttribute('val') / 100000.0 - 1.0));
                }
            }
        }
        $requiredPoints = ($totalLines * $fontPoints * 1.3) + $spacingPoints + (($topInset + $bottomInset) / 12700.0) + 12.0;
        return (int)ceil($requiredPoints * 12700.0);
    };

    for ($i = 0; $i < $sourceZip->numFiles; $i++) {
        $entry = $sourceZip->statIndex($i);
        $entryName = is_array($entry) ? (string)($entry['name'] ?? '') : '';
        if (!preg_match('~^ppt/slides/slide\d+\.xml$~', $entryName)) continue;
        $slideXml = $sourceZip->getFromName($entryName);
        if (!is_string($slideXml)) continue;
        $previousErrors = libxml_use_internal_errors(true);
        $slide = new DOMDocument();
        $slideLoaded = $slide->loadXML($slideXml, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrors);
        if (!$slideLoaded) continue;
        $trees = $slide->getElementsByTagNameNS($ppt, 'spTree');
        $tree = $trees->item(0);
        if (!$tree instanceof DOMElement) continue;
        $slideNames[] = $entryName;
        foreach ($tree->childNodes as $shape) {
            if (!$shape instanceof DOMElement || !in_array($shape->localName, ['sp','pic','graphicFrame','cxnSp','grpSp'], true)) continue;
            $bounds = $shapeTransform($shape);
            if ($bounds === null) continue;
            $currentHeight = (int)$bounds['ext']->getAttribute('cy');
            $fitHeight = $fitTextHeight($shape, (int)$bounds['ext']->getAttribute('cx'));
            if ($fitHeight !== null && $fitHeight > $currentHeight) $bounds['bottom'] = $bounds['top'] + $fitHeight;
            $minX = min($minX, $bounds['left']); $minY = min($minY, $bounds['top']);
            $maxX = max($maxX, $bounds['right']); $maxY = max($maxY, $bounds['bottom']);
        }
    }
    $sourceZip->close();

    if (!$slideNames || ($minX >= 0 && $minY >= 0 && $maxX <= $oldWidth && $maxY <= $oldHeight)) return $sourcePath;
    $shiftX = max(0.0, ceil(-$minX)); $shiftY = max(0.0, ceil(-$minY));
    $margin = 0.2 * 914400;
    $newWidth = (int)ceil(max($oldWidth + $shiftX, $maxX + $shiftX + ($maxX > $oldWidth ? $margin : 0)));
    $newHeight = (int)ceil(max($oldHeight + $shiftY, $maxY + $shiftY + ($maxY > $oldHeight ? $margin : 0)));
    $maxSlideSide = (int)(300 * 914400);
    if ($newWidth > $maxSlideSide || $newHeight > $maxSlideSide) throw new RuntimeException('PPTX content exceeds the safe preview canvas size.');

    $expandedPath = $workDirectory . DIRECTORY_SEPARATOR . 'e.pptx';
    if (!copy($sourcePath, $expandedPath)) throw new RuntimeException('PPTX preview copy could not be created.');
    $expandedZip = new ZipArchive();
    if ($expandedZip->open($expandedPath) !== true) { @unlink($expandedPath); throw new RuntimeException('PPTX preview copy could not be opened.'); }
    try {
        foreach ($slideNames as $entryName) {
            $slideXml = $expandedZip->getFromName($entryName);
            if (!is_string($slideXml)) continue;
            $previousErrors = libxml_use_internal_errors(true);
            $slide = new DOMDocument();
            $slideLoaded = $slide->loadXML($slideXml, LIBXML_NONET | LIBXML_COMPACT);
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
            if (!$slideLoaded) continue;
            $trees = $slide->getElementsByTagNameNS($ppt, 'spTree');
            $tree = $trees->item(0);
            if (!$tree instanceof DOMElement) continue;
            $changed = false;
            foreach ($tree->childNodes as $shape) {
                if (!$shape instanceof DOMElement || !in_array($shape->localName, ['sp','pic','graphicFrame','cxnSp','grpSp'], true)) continue;
                $bounds = $shapeTransform($shape);
                if ($bounds === null) continue;
                $currentHeight = (int)$bounds['ext']->getAttribute('cy');
                $fitHeight = $fitTextHeight($shape, (int)$bounds['ext']->getAttribute('cx'));
                if ($fitHeight !== null && $fitHeight > $currentHeight) { $bounds['ext']->setAttribute('cy', (string)$fitHeight); $changed = true; }
                if ($shiftX !== 0.0) { $bounds['off']->setAttribute('x', (string)((int)$bounds['off']->getAttribute('x') + (int)$shiftX)); $changed = true; }
                if ($shiftY !== 0.0) { $bounds['off']->setAttribute('y', (string)((int)$bounds['off']->getAttribute('y') + (int)$shiftY)); $changed = true; }
            }
            if ($changed) {
                if ($expandedZip->deleteName($entryName) !== true || $expandedZip->addFromString($entryName, $slide->saveXML()) !== true) throw new RuntimeException('PPTX slide geometry could not be updated.');
            }
        }
        $presentationXml = $expandedZip->getFromName('ppt/presentation.xml');
        $previousErrors = libxml_use_internal_errors(true);
        $presentation = new DOMDocument();
        $presentationLoaded = is_string($presentationXml) && $presentation->loadXML($presentationXml, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrors);
        if (!$presentationLoaded) throw new RuntimeException('PPTX presentation geometry is invalid.');
        $sizes = $presentation->getElementsByTagNameNS($ppt, 'sldSz');
        $slideSize = $sizes->item(0);
        if (!$slideSize instanceof DOMElement) throw new RuntimeException('PPTX slide size is unavailable.');
        $slideSize->setAttribute('cx', (string)$newWidth);
        $slideSize->setAttribute('cy', (string)$newHeight);
        $slideSize->setAttribute('type', 'custom');
        $presentationXml = $presentation->saveXML();
        if (!is_string($presentationXml) || $expandedZip->deleteName('ppt/presentation.xml') !== true || $expandedZip->addFromString('ppt/presentation.xml', $presentationXml) !== true) throw new RuntimeException('PPTX preview canvas could not be updated.');
        $expandedZip->close();
    } catch (Throwable $error) {
        $expandedZip->close();
        @unlink($expandedPath);
        throw $error;
    }
    return $expandedPath;
}

function echo_tool_run_libreoffice(array $file, string $outDir, string $target): string
{
    $exe = echo_tool_libreoffice();
    if (!$exe) throw new RuntimeException('LibreOffice is not available. Install LibreOffice Portable to ECHO\\private-tools\\LibreOfficePortable, or set ECHO_LIBREOFFICE_PATH to soffice.exe in Apache’s environment and restart Apache.');
    if (!in_array($target, ['pdf','docx','xlsx','pptx','txt','csv','html','rtf','odt','ods','odp'], true)) throw new RuntimeException('That output format is not allowed.');
    $profile = $outDir . DIRECTORY_SEPARATOR . 'lo-profile';
    $convertTarget = $target;
    if ($target === 'pdf') {
        // Select the matching Writer, Calc, or Impress PDF exporter explicitly
        // so each Office family uses its own full-document export path.
        $sourceExt = strtolower((string)($file['ext'] ?? pathinfo($file['path'], PATHINFO_EXTENSION)));
        $pdfFilters = [
            'doc'=>'writer_pdf_Export','docx'=>'writer_pdf_Export','rtf'=>'writer_pdf_Export','odt'=>'writer_pdf_Export','html'=>'writer_pdf_Export',
            'xls'=>'calc_pdf_Export','xlsx'=>'calc_pdf_Export','ods'=>'calc_pdf_Export','csv'=>'calc_pdf_Export',
            'ppt'=>'impress_pdf_Export','pptx'=>'impress_pdf_Export','odp'=>'impress_pdf_Export',
        ];
        if (isset($pdfFilters[$sourceExt])) $convertTarget = 'pdf:' . $pdfFilters[$sourceExt];
    }
    $cmd = [$exe, '-env:UserInstallation=file:///' . str_replace('\\','/', $profile), '--headless', '--nologo', '--nodefault', '--nolockcheck', '--convert-to', $convertTarget, '--outdir', $outDir, $file['path']];
    $result = echo_run_process($cmd, $outDir, 120, 1048576);
    $stdout = $result['stdout']; $stderr = $result['stderr']; $code = $result['code'];
    // LibreOffice writes output using the staged input path's basename, not the
    // original client filename stored separately in $file['name'].
    $base = pathinfo($file['path'], PATHINFO_FILENAME);
    $candidate = $outDir . DIRECTORY_SEPARATOR . $base . '.' . $target;
    // On Windows, the process exit status can be non-zero even when LibreOffice
    // completed the export and left a usable output file. Validate the artifact
    // itself before treating the conversion as failed.
    if (!is_file($candidate) || filesize($candidate) < 1) {
        throw new RuntimeException('LibreOffice exited with code ' . $code . ' and produced no ' . strtoupper($target) . ' output. ' . trim(mb_substr($stderr ?: $stdout, 0, 300)));
    }
    echo_tool_validate_generated($candidate,$target);
    return $candidate;
}

/** Extract rendered text and build cross-family Office outputs via LibreOffice UNO. */
function echo_tool_run_universal_office(array $file, string $outDir, string $target): string
{
    if ($target === 'pdf') return strtolower($file['ext']) === 'pdf' ? $file['path'] : echo_tool_run_libreoffice($file, $outDir, 'pdf');
    $sourceExt = strtolower($file['ext']);
    if ($sourceExt === $target) return $file['path'];
    $families = [
        'doc'=>'word','docx'=>'word','rtf'=>'word','odt'=>'word',
        'xls'=>'spreadsheet','xlsx'=>'spreadsheet','csv'=>'spreadsheet','ods'=>'spreadsheet',
        'ppt'=>'presentation','pptx'=>'presentation','odp'=>'presentation',
        'txt'=>'text','html'=>'text'
    ];
    if (isset($families[$sourceExt], $families[$target]) && $families[$sourceExt] === $families[$target]) {
        return echo_tool_run_libreoffice($file, $outDir, $target);
    }
    $exe = echo_tool_libreoffice();
    if (!$exe) throw new RuntimeException('LibreOffice is required for document conversion.');
    $programDir = dirname($exe);
    $python = $programDir . DIRECTORY_SEPARATOR . (PHP_OS_FAMILY === 'Windows' ? 'python.exe' : 'python');
    $bridge = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'private-tools' . DIRECTORY_SEPARATOR . 'universal-converter.py';
    if (!is_file($python) || !is_file($bridge)) {
        throw new RuntimeException('Universal cross-format conversion needs the bundled LibreOffice Python UNO runtime. Restore private-tools\LibreOfficePortable or configure its program folder.');
    }

    // LibreOffice renders every supported input family to PDF. PDFParser then
    // extracts the visible text, which is used to build the selected target.
    if (in_array($sourceExt, ['txt', 'csv'], true)) {
        $text = file_get_contents($file['path']);
    } else {
        $pdfPath = strtolower($file['ext']) === 'pdf'
            ? $file['path']
            : echo_tool_run_libreoffice($file, $outDir, 'pdf');
        $autoload = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
        if (!is_file($autoload)) throw new RuntimeException('PDF text extraction is unavailable because the installed PHP libraries are missing.');
        require_once $autoload;
        try {
            $parser = new \Smalot\PdfParser\Parser();
            $text = $parser->parseFile($pdfPath)->getText();
        } catch (Throwable $e) {
            throw new RuntimeException('The source could not be read as a PDF. It may be encrypted or damaged.');
        }
    }
    $text = trim(str_replace("\0", '', (string)$text));
    if ($text === '') throw new RuntimeException('No selectable text was found. Scanned PDFs need OCR before they can be converted to editable formats.');
    if (strlen($text) > 5_000_000) $text = substr($text, 0, 5_000_000);
    $textPath = $outDir . DIRECTORY_SEPARATOR . bin2hex(random_bytes(12)) . '.txt';
    if (file_put_contents($textPath, $text, LOCK_EX) !== strlen($text)) throw new RuntimeException('Could not prepare the extracted document text.');
    @chmod($textPath, 0600);

    $output = $outDir . DIRECTORY_SEPARATOR . bin2hex(random_bytes(12)) . '.' . $target;
    $profile = $outDir . DIRECTORY_SEPARATOR . 'uno-profile-' . bin2hex(random_bytes(8));
    $result = echo_run_process([$python, $bridge, $textPath, $output, $target, $profile], $outDir, 120, 1048576);
    @unlink($textPath);
    if ($result['code'] !== 0 || !is_file($output) || filesize($output) < 1) {
        $detail = trim($result['stderr'] . ' ' . $result['stdout']);
        throw new RuntimeException('LibreOffice could not create the flattened ' . strtoupper($target) . ' output. ' . mb_substr($detail, 0, 240));
    }
    echo_tool_validate_generated($output, $target);
    return $output;
}

function echo_tool_store_output(string $path, string $name, string $mime, int $originalSize): array
{
    if (!is_file($path) || filesize($path) < 1) throw new RuntimeException('The processing engine produced an empty output.');
    $id = bin2hex(random_bytes(24));
    $stored = echo_tool_temp_dir() . DIRECTORY_SEPARATOR . $id . '.' . strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!copy($path, $stored)) throw new RuntimeException('Could not keep the generated output safely.');
    @chmod($stored, 0600);
    $_SESSION['echo_tool_outputs'][$_POST['tool']] = ['id'=>$id, 'path'=>$stored, 'name'=>$name, 'mime'=>$mime, 'size'=>filesize($stored), 'original_size'=>$originalSize, 'created'=>time()];
    return ['name'=>$name, 'mime'=>$mime, 'size'=>(int)filesize($stored), 'original_size'=>$originalSize];
}

function echo_tool_current_output(string $tool): array
{
    $item = $_SESSION['echo_tool_outputs'][$tool] ?? null;
    if (!is_array($item) || ($item['created'] ?? 0) < time()-3600 || !is_file($item['path'] ?? '')) throw new RuntimeException('There is no recent generated file. Process a file first.');
    if (!str_starts_with(realpath($item['path']), realpath(echo_tool_temp_dir()) . DIRECTORY_SEPARATOR)) throw new RuntimeException('The generated file is unavailable.');
    return $item;
}

if (PHP_SAPI !== 'cli' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) echo_tool_fail('Your security token expired. Refresh the page and try again.', 403);
    // Leave headroom over the external-tool timeout so PHP can return an error response.
    @set_time_limit(180);
    $tool = $_POST['tool'] ?? '';
    if (!in_array($tool, ['pdf','microsoft','compressor'], true)) echo_tool_fail('Invalid tool.');
    $action = $_POST['action'] ?? '';
    if ($action === 'process' && !auth_rate_limit_allow($pdo, 'file-tool-process', (string)current_user_id(), 10, 3600)) {
        echo_tool_fail('Processing limit reached. Please try again later.', 429);
    }
    try {
        if ($action === 'download') {
            $item = echo_tool_current_output($tool);
            $asciiName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $item['name']) ?: 'echo-output';
            header('Content-Type: ' . $item['mime']); header('Content-Length: ' . $item['size']);
            header('Content-Disposition: attachment; filename="' . $asciiName . '"; filename*=UTF-8\'\'' . rawurlencode($item['name']));
            header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store, private');
            readfile($item['path']); exit;
        }
        if ($action === 'save') {
            global $pdo;
            $item = echo_tool_current_output($tool);
            $stored = bin2hex(random_bytes(16)) . '.' . strtolower(pathinfo($item['name'], PATHINFO_EXTENSION));
            $dest = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $stored;
            if (!is_dir(dirname($dest)) || !is_writable(dirname($dest))) throw new RuntimeException('ECHO uploads storage is unavailable or not writable.');
            if (!copy($item['path'], $dest) || filesize($dest) !== (int)$item['size']) { @unlink($dest); throw new RuntimeException('The generated file could not be copied into ECHO Documents.'); }
            try {
                $pdo->beginTransaction();
                $q=$pdo->prepare('INSERT INTO documents (user_id,file_name,file_path,file_type,file_size,category_id,extracted_text) VALUES (?,?,?,?,?,NULL,?)');
                $q->execute([current_user_id(), $item['name'], $stored, $item['mime'], (int)$item['size'], '']);
                $docId=(int)$pdo->lastInsertId();
                log_activity($pdo, 'FILE_TOOL_SAVE', $docId);
                $pdo->commit();
            } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); @unlink($dest); throw $e; }
            echo_tool_json(200, ['ok'=>true,'message'=>'Saved to ECHO Documents.','document_id'=>$docId]);
        }
        if ($action !== 'process') echo_tool_fail('Unknown operation.');
        // File conversion can take minutes; keep other requests for this user responsive.
        session_write_close();
        $dir=echo_tool_temp_dir(); $work=$dir . DIRECTORY_SEPARATOR . bin2hex(random_bytes(16)); $original=0; $output=''; $name=''; $mime='application/octet-stream'; $quality=max(30,min(95,(int)($_POST['quality'] ?? 82)));
        if ($tool === 'pdf') {
            $files=$_FILES['files'] ?? null;
            if (!$files || !isset($files['name']) || !is_array($files['name'])) {
                $f=$_FILES['file'] ?? null; if (!$f) throw new RuntimeException('Choose an image to convert.');
                $files=['name'=>[$f['name']],'type'=>[$f['type']],'tmp_name'=>[$f['tmp_name']],'error'=>[$f['error']],'size'=>[$f['size']]];
            }
            if (count($files['name'])<1 || count($files['name'])>10) throw new RuntimeException('Select between 1 and 10 images.');
            $images=[]; foreach (array_keys($files['name']) as $i) { $one=[]; foreach (['name','type','tmp_name','error','size'] as $k) $one[$k]=$files[$k][$i]; $images[]=echo_tool_uploaded($one,['jpg'=>1,'jpeg'=>1,'png'=>1,'webp'=>1]); $original += $images[count($images)-1]['size']; if($original>52428800) throw new RuntimeException('The combined image input limit is 50 MB.'); }
            $output=$work.'.pdf'; echo_tool_images_pdf($images,$output,$quality); $name='echo-converted-images.pdf'; $mime='application/pdf';
        } elseif ($tool === 'microsoft') {
            $file=echo_tool_uploaded($_FILES['file'] ?? [], array_fill_keys(['doc','docx','xls','xlsx','ppt','pptx','pdf','csv','txt','rtf','odt','ods','odp'],1));
            $source=strtolower($_POST['source_format'] ?? 'auto'); if($source!=='auto' && $source!==$file['ext']) throw new RuntimeException('The selected input format does not match the file extension.');
            $target=strtolower($_POST['target'] ?? 'pdf'); $original=$file['size']; $inputPath=$dir . DIRECTORY_SEPARATOR . bin2hex(random_bytes(12)) . '.' . $file['ext']; if(!copy($file['path'],$inputPath)) throw new RuntimeException('Could not stage the input for LibreOffice.'); $file['path']=$inputPath; $targetPath=echo_tool_run_universal_office($file,$dir,$target); $output=$targetPath; $name=pathinfo($file['name'],PATHINFO_FILENAME).'.'.$target;
            $mime=match($target){'pdf'=>'application/pdf','docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document','xlsx'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','pptx'=>'application/vnd.openxmlformats-officedocument.presentationml.presentation','txt'=>'text/plain','csv'=>'text/csv','rtf'=>'application/rtf','html'=>'text/html','odt'=>'application/vnd.oasis.opendocument.text','ods'=>'application/vnd.oasis.opendocument.spreadsheet','odp'=>'application/vnd.oasis.opendocument.presentation',default=>'application/octet-stream'};
        } else {
            $mode=$_POST['mode'] ?? '';
            if ($mode === 'pdf') {
                $file=echo_tool_uploaded($_FILES['file'] ?? [], ['pdf'=>1]); $original=$file['size'];
                $preset=(string)($_POST['pdf_preset'] ?? 'balanced');
                $output=echo_tool_run_ghostscript($file,$dir,$work,$preset);
                $name=pathinfo($file['name'],PATHINFO_FILENAME).'-compressed.pdf'; $mime='application/pdf';
            } elseif ($mode === 'images') {
                $file=echo_tool_uploaded($_FILES['file'] ?? [], ['jpg'=>1,'jpeg'=>1,'png'=>1,'webp'=>1]); $original=$file['size'];
                $outExt=$file['ext']==='jpeg'?'jpg':$file['ext']; $output=$work.'.'.$outExt;
                if ($outExt==='png') { $src=@imagecreatefrompng($file['path']); if(!$src) throw new RuntimeException('PNG could not be decoded.'); imagesavealpha($src,true); $ok=imagepng($src,$output,(int)round((100-$quality)*9/100)); imagedestroy($src); $mime='image/png'; }
                elseif ($outExt==='webp') { if(!function_exists('imagewebp')) throw new RuntimeException('This PHP GD build does not support WebP.'); $src=@imagecreatefromwebp($file['path']); if(!$src) throw new RuntimeException('WebP could not be decoded.'); $ok=imagewebp($src,$output,$quality); imagedestroy($src); $mime='image/webp'; }
                else { echo_tool_jpeg($file,$output,$quality); $ok=true; $mime='image/jpeg'; }
                if (!$ok || !is_file($output) || filesize($output)<1) throw new RuntimeException('GD could not produce a valid compressed image.');
                $name=pathinfo($file['name'],PATHINFO_FILENAME).'.'.$outExt;
            } elseif ($mode === 'zip') {
                $fs=$_FILES['files'] ?? null; if(!$fs || !is_array($fs['name']) || count($fs['name'])<1 || count($fs['name'])>10) throw new RuntimeException('Select between 1 and 10 files to archive.');
                $output=$work.'.zip'; $zip=new ZipArchive(); if($zip->open($output,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true) throw new RuntimeException('A ZIP archive could not be created.');
                $names=[];
                try { foreach(array_keys($fs['name']) as $i) { $one=[]; foreach(['name','type','tmp_name','error','size'] as $k)$one[$k]=$fs[$k][$i]; $file=echo_tool_uploaded($one,array_fill_keys(['pdf','txt','jpg','jpeg','png','webp','doc','docx','xls','xlsx','ppt','pptx','csv','rtf'],1)); $original+=$file['size']; if($original>52428800) throw new RuntimeException('The combined ZIP input limit is 50 MB.'); $entry=echo_tool_safe_name($file['name'],'file'); $base=$entry;$n=2;while(isset($names[strtolower($entry)])){$entry=pathinfo($base,PATHINFO_FILENAME).'_'.$n++.'.'.pathinfo($base,PATHINFO_EXTENSION);} $names[strtolower($entry)]=true; if(!$zip->addFile($file['path'],$entry)) throw new RuntimeException('Could not add a file to the ZIP archive.'); } } catch(Throwable $e){$zip->close();@unlink($output);throw $e;} $zip->close(); if(!is_file($output)||filesize($output)<22) throw new RuntimeException('The ZIP archive failed validation.'); $name='echo-archive.zip';$mime='application/zip';
            } else throw new RuntimeException('Choose image compression or ZIP archive creation.');
        }
        if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) throw new RuntimeException('Your session expired during processing. Please sign in and try again.');
        require_login();
        $result=echo_tool_store_output($output,$name,$mime,$original); $result['savings']=$original-(int)$result['size']; $result['savings_percent']=$original>0?round(($result['savings']/$original)*100,1):0; $result['ok']=true;
        echo_tool_json(200,$result);
    } catch (Throwable $e) {
        error_log('ECHO file tools: '.$e->getMessage());
        echo_tool_fail($e instanceof RuntimeException ? $e->getMessage() : 'Processing failed. Check the PHP error log for details.', 422);
    }
}
