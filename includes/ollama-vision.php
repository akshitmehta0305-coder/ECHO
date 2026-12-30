<?php
declare(strict_types=1);

const ECHO_OLLAMA_VISION_MODEL = 'granite3.2-vision:2b';
const ECHO_OLLAMA_VISION_URL = 'http://127.0.0.1:11434/api/generate';
const ECHO_OLLAMA_VISION_MAX_UPLOAD_BYTES = 15 * 1024 * 1024;
const ECHO_OLLAMA_VISION_MAX_SOURCE_SIDE = 10000;
const ECHO_OLLAMA_VISION_MAX_SOURCE_PIXELS = 12000000;
const ECHO_OLLAMA_VISION_MAX_OUTPUT_SIDE = 640;
const ECHO_OLLAMA_VISION_MAX_NORMALIZED_BYTES = 5 * 1024 * 1024;
const ECHO_OLLAMA_VISION_MAX_RESPONSE_BYTES = 30000;
const ECHO_OLLAMA_VISION_CONNECT_TIMEOUT_SECONDS = 5;
const ECHO_OLLAMA_VISION_TIMEOUT_SECONDS = 240;

final class EchoOllamaVisionException extends RuntimeException
{
    public function __construct(string $message, public readonly int $httpStatus)
    {
        parent::__construct($message);
    }
}

/** Run a fixed native Windows command without passing arguments through a shell. */
function echo_ollama_vision_run_windows_command(array $command): array
{
    $windowsRoot = getenv('SystemRoot');
    if (!is_string($windowsRoot) || $windowsRoot === '' || !function_exists('proc_open')) {
        throw new EchoOllamaVisionException('Secure temporary image storage is unavailable.', 503);
    }
    $pipes = [];
    $process = @proc_open(
        $command,
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        null,
        null,
        ['bypass_shell' => true]
    );
    if (!is_resource($process)) {
        throw new EchoOllamaVisionException('Secure temporary image storage is unavailable.', 503);
    }
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $stdout = '';
    $stderr = '';
    $deadline = microtime(true) + 10;
    $exitCode = -1;
    $timedOut = false;
    do {
        $stdout .= (string)stream_get_contents($pipes[1]);
        $stderr .= (string)stream_get_contents($pipes[2]);
        if (strlen($stdout) > 256 || strlen($stderr) > 1024) {
            @proc_terminate($process);
            break;
        }
        $status = proc_get_status($process);
        if (!$status['running']) {
            $exitCode = (int)$status['exitcode'];
            break;
        }
        if (microtime(true) >= $deadline) {
            $timedOut = true;
            @proc_terminate($process);
            break;
        }
        usleep(50000);
    } while (true);
    $stdout .= (string)stream_get_contents($pipes[1]);
    $stderr .= (string)stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $closeCode = proc_close($process);
    if ($exitCode < 0) {
        $exitCode = $closeCode;
    }
    if ($timedOut || $exitCode !== 0 || strlen($stdout) > 256 || strlen($stderr) > 1024) {
        throw new EchoOllamaVisionException('Secure temporary image storage is unavailable.', 503);
    }
    return [$exitCode, trim($stdout)];
}

/** Restrict and verify the new directory for the exact Windows worker identity. */
function echo_ollama_vision_secure_temp_directory(string $directory): void
{
    if (PHP_OS_FAMILY !== 'Windows') {
        throw new EchoOllamaVisionException('Secure temporary image storage is unavailable.', 503);
    }
    $windowsRoot = getenv('SystemRoot');
    if (!is_string($windowsRoot) || $windowsRoot === '') {
        throw new EchoOllamaVisionException('Secure temporary image storage is unavailable.', 503);
    }
    $whoami = $windowsRoot . '\\System32\\whoami.exe';
    $icacls = $windowsRoot . '\\System32\\icacls.exe';
    if (!is_file($whoami) || !is_file($icacls)) {
        throw new EchoOllamaVisionException('Secure temporary image storage is unavailable.', 503);
    }
    [$identityStatus, $identityOutput] = echo_ollama_vision_run_windows_command([
        $whoami, '/user', '/fo', 'csv', '/nh',
    ]);
    $identityFields = str_getcsv(trim($identityOutput));
    if ($identityStatus !== 0 || count($identityFields) !== 2
        || !preg_match('/^S-1-(?:[0-9]+-)*[0-9]+$/', $identityFields[1])
        || trim($identityFields[0]) === ''
    ) {
        throw new EchoOllamaVisionException('Secure temporary image storage is unavailable.', 503);
    }
    $identityName = trim($identityFields[0]);
    $identitySid = trim($identityFields[1]);

    [$setStatus] = echo_ollama_vision_run_windows_command([
        $icacls, $directory, '/inheritance:r', '/grant:r', '*' . $identitySid . ':(OI)(CI)F', '/Q',
    ]);
    if ($setStatus !== 0) {
        throw new EchoOllamaVisionException('Secure temporary image storage is unavailable.', 503);
    }
    [$verifyStatus, $verifyOutput] = echo_ollama_vision_run_windows_command([$icacls, $directory, '/Q']);
    $aclLines = preg_grep('/:\\(/', preg_split('/\\r\\n|\\r|\\n/', $verifyOutput) ?: []) ?: [];
    if ($verifyStatus !== 0 || count($aclLines) !== 1) {
        throw new EchoOllamaVisionException('Secure temporary image storage is unavailable.', 503);
    }
    $aclLine = trim((string)reset($aclLines));
    $expectedAcl = preg_quote($directory, '/') . '\\s+' . preg_quote($identityName, '/') . ':\\(OI\\)\\(CI\\)\\(F\\)';
    if (!preg_match('/^' . $expectedAcl . '$/i', $aclLine)) {
        throw new EchoOllamaVisionException('Secure temporary image storage is unavailable.', 503);
    }
}

function echo_ollama_vision_path_is_within(string $path, string $parent): bool
{
    $path = strtolower(str_replace('/', '\\', rtrim($path, '\\/')));
    $parent = strtolower(str_replace('/', '\\', rtrim($parent, '\\/')));
    return $path === $parent || str_starts_with($path, $parent . '\\');
}

/** Create and ACL-protect a random work directory outside the web root. */
function echo_ollama_vision_create_temp_dir(): string
{
    $resolvedBase = realpath(sys_get_temp_dir());
    $projectRoot = realpath(dirname(__DIR__));
    $documentRoot = isset($_SERVER['DOCUMENT_ROOT']) && is_string($_SERVER['DOCUMENT_ROOT'])
        ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
    if ($resolvedBase === false || $projectRoot === false
        || echo_ollama_vision_path_is_within($resolvedBase, $projectRoot)
        || ($documentRoot !== false && echo_ollama_vision_path_is_within($resolvedBase, $documentRoot))
    ) {
        throw new EchoOllamaVisionException('Secure temporary image storage is unavailable.', 503);
    }
    $base = rtrim($resolvedBase, DIRECTORY_SEPARATOR);
    $directory = $base . DIRECTORY_SEPARATOR . 'echo-photo-intelligence-' . bin2hex(random_bytes(16));
    if (!@mkdir($directory, 0700) || !is_dir($directory)) {
        throw new EchoOllamaVisionException('A private temporary folder could not be created.', 500);
    }
    try {
        echo_ollama_vision_secure_temp_directory($directory);
    } catch (Throwable) {
        @rmdir($directory);
        throw new EchoOllamaVisionException('Secure temporary image storage is unavailable.', 503);
    }
    $resolvedDirectory = realpath($directory);
    if ($resolvedDirectory === false || dirname($resolvedDirectory) !== $resolvedBase || is_link($directory)) {
        @rmdir($directory);
        throw new EchoOllamaVisionException('Secure temporary image storage is unavailable.', 503);
    }
    return $directory;
}

/** Validate, decode, orient, resize, and re-encode an uploaded raster image. */
function echo_ollama_vision_prepare_upload(array $upload, string $directory): array
{
    $error = (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== UPLOAD_ERR_OK) {
        $status = in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 413 : 400;
        $message = match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Image exceeds the upload size limit.',
            UPLOAD_ERR_PARTIAL => 'Image upload was incomplete. Please retry.',
            UPLOAD_ERR_NO_FILE => 'Choose an image first.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION => 'The server could not receive the image.',
            default => 'Image upload failed. Please retry.',
        };
        if (in_array($error, [UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION], true)) {
            $status = 500;
        }
        throw new EchoOllamaVisionException($message, $status);
    }

    $temporaryUpload = $upload['tmp_name'] ?? null;
    if (!is_string($temporaryUpload) || $temporaryUpload === '' || !is_uploaded_file($temporaryUpload)) {
        throw new EchoOllamaVisionException('The uploaded image is unavailable. Select it again.', 400);
    }

    $name = basename(str_replace('\\', '/', (string)($upload['name'] ?? '')));
    $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $allowed = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];
    if (!isset($allowed[$extension])) {
        throw new EchoOllamaVisionException('Supported image formats are JPG, PNG, and WebP.', 415);
    }

    $reportedSize = filter_var($upload['size'] ?? null, FILTER_VALIDATE_INT);
    $actualSize = @filesize($temporaryUpload);
    if ($reportedSize === false || $reportedSize === null || !is_int($actualSize)
        || $reportedSize < 1 || $actualSize < 1
    ) {
        throw new EchoOllamaVisionException('The uploaded image is empty or invalid.', 422);
    }
    if ($reportedSize > ECHO_OLLAMA_VISION_MAX_UPLOAD_BYTES || $actualSize > ECHO_OLLAMA_VISION_MAX_UPLOAD_BYTES) {
        throw new EchoOllamaVisionException('Image must be no larger than 15 MB.', 413);
    }
    if ($reportedSize !== $actualSize) {
        throw new EchoOllamaVisionException('The uploaded image size could not be verified.', 422);
    }

    if (!class_exists('finfo')) {
        throw new EchoOllamaVisionException('Image type validation is unavailable on this server.', 503);
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $detectedMime = $finfo->file($temporaryUpload);
    if (!is_string($detectedMime) || $detectedMime !== $allowed[$extension]) {
        throw new EchoOllamaVisionException('The file extension does not match its image content.', 415);
    }

    $imageInfo = @getimagesize($temporaryUpload);
    if (!is_array($imageInfo) || !isset($imageInfo[0], $imageInfo[1], $imageInfo['mime'])
        || $imageInfo['mime'] !== $detectedMime
    ) {
        throw new EchoOllamaVisionException('The selected file is not a valid supported image.', 422);
    }
    $sourceWidth = (int)$imageInfo[0];
    $sourceHeight = (int)$imageInfo[1];
    if ($sourceWidth < 1 || $sourceHeight < 1
        || $sourceWidth > ECHO_OLLAMA_VISION_MAX_SOURCE_SIDE
        || $sourceHeight > ECHO_OLLAMA_VISION_MAX_SOURCE_SIDE
        || $sourceWidth * $sourceHeight > ECHO_OLLAMA_VISION_MAX_SOURCE_PIXELS
    ) {
        throw new EchoOllamaVisionException('Image dimensions exceed the safe limit of 10,000 pixels per side and 12 megapixels.', 413);
    }

    $decoder = match ($detectedMime) {
        'image/jpeg' => 'imagecreatefromjpeg',
        'image/png' => 'imagecreatefrompng',
        'image/webp' => 'imagecreatefromwebp',
        default => '',
    };
    if ($decoder === '' || !function_exists($decoder) || !function_exists('imagecreatetruecolor') || !function_exists('imagepng')) {
        throw new EchoOllamaVisionException('This image format is unavailable in PHP GD.', 503);
    }

    $source = false;
    $target = false;
    try {
        $source = @$decoder($temporaryUpload);
        if ($source === false) {
            throw new EchoOllamaVisionException('GD could not decode this image. Try saving it as JPG, PNG, or WebP.', 422);
        }
        $source = echo_ollama_vision_apply_orientation($source, $temporaryUpload, $detectedMime);
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $scale = min(
            ECHO_OLLAMA_VISION_MAX_OUTPUT_SIDE / $sourceWidth,
            ECHO_OLLAMA_VISION_MAX_OUTPUT_SIDE / $sourceHeight,
            1.0
        );
        $outputWidth = max(1, (int)round($sourceWidth * $scale));
        $outputHeight = max(1, (int)round($sourceHeight * $scale));

        $target = @imagecreatetruecolor($outputWidth, $outputHeight);
        if ($target === false) {
            throw new EchoOllamaVisionException('There is not enough memory to prepare this image.', 422);
        }
        imagealphablending($target, false);
        imagesavealpha($target, true);
        $transparent = imagecolorallocatealpha($target, 0, 0, 0, 127);
        imagefill($target, 0, 0, $transparent);
        if (!@imagecopyresampled($target, $source, 0, 0, 0, 0, $outputWidth, $outputHeight, $sourceWidth, $sourceHeight)) {
            throw new EchoOllamaVisionException('GD could not resize this image.', 422);
        }

        $outputPath = $directory . DIRECTORY_SEPARATOR . 'normalized.png';
        if (!@imagepng($target, $outputPath, 6) || !is_file($outputPath)) {
            throw new EchoOllamaVisionException('GD could not create a safe image for analysis.', 500);
        }
        @chmod($outputPath, 0600);
        clearstatcache(true, $outputPath);
        $outputBytes = @filesize($outputPath);
        $outputInfo = @getimagesize($outputPath);
        if (!is_int($outputBytes) || $outputBytes < 1 || $outputBytes > ECHO_OLLAMA_VISION_MAX_NORMALIZED_BYTES
            || !is_array($outputInfo) || ($outputInfo['mime'] ?? '') !== 'image/png'
            || (int)($outputInfo[0] ?? 0) !== $outputWidth || (int)($outputInfo[1] ?? 0) !== $outputHeight
        ) {
            throw new EchoOllamaVisionException('The normalized image could not be verified.', 500);
        }
        $imageHash = @hash_file('sha256', $outputPath);
        if (!is_string($imageHash)) {
            throw new EchoOllamaVisionException('The normalized image could not be verified.', 500);
        }

        return [
            'path' => $outputPath,
            'mime' => 'image/png',
            'width' => $outputWidth,
            'height' => $outputHeight,
            'bytes' => $outputBytes,
            'sha256' => $imageHash,
        ];
    } finally {
        if ($source !== false) {
            imagedestroy($source);
        }
        if ($target !== false) {
            imagedestroy($target);
        }
    }
}

/** Apply common JPEG EXIF orientations before the metadata is stripped. */
function echo_ollama_vision_apply_orientation($image, string $path, string $mime)
{
    if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) {
        return $image;
    }
    $metadata = @exif_read_data($path);
    $orientation = (int)($metadata['Orientation'] ?? 1);
    if ($orientation === 2) {
        @imageflip($image, IMG_FLIP_HORIZONTAL);
    } elseif ($orientation === 4) {
        @imageflip($image, IMG_FLIP_VERTICAL);
    } elseif (in_array($orientation, [3, 6, 8], true)) {
        $angle = $orientation === 3 ? 180 : ($orientation === 6 ? -90 : 90);
        $background = imagecolorallocatealpha($image, 0, 0, 0, 127);
        $rotated = @imagerotate($image, $angle, $background);
        if ($rotated !== false) {
            imagedestroy($image);
            return $rotated;
        }
    }
    return $image;
}

/** Build a fixed local Ollama request with constrained JSON output. */
function echo_ollama_vision_build_payload(string $imageBase64): string
{
    // Match the constrained output size to the concise limits requested below.
    $schema = [
        'type' => 'object',
        'properties' => [
            'short_description' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 400],
            'visible_observations' => [
                'type' => 'array', 'minItems' => 1, 'maxItems' => 3,
                'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 300],
            ],
            'readable_text' => [
                'type' => 'array', 'maxItems' => 5,
                'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 250],
            ],
            'educational_explanation' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1500],
            'key_facts' => [
                'type' => 'array', 'minItems' => 1, 'maxItems' => 3,
                'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 300],
            ],
            'uncertainties' => [
                'type' => 'array', 'maxItems' => 3,
                'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 300],
            ],
            'confidence' => ['type' => 'string', 'enum' => ['low', 'medium', 'high']],
        ],
        'required' => [
            'short_description', 'visible_observations', 'readable_text',
            'educational_explanation', 'key_facts', 'uncertainties', 'confidence',
        ],
        'additionalProperties' => false,
    ];
    $prompt = 'Analyze only what is visible in this image for educational purposes. Separate visible evidence from interpretation. Do not guess identities, locations, dates, causes, or scientific conclusions that the image cannot establish. Return exactly one JSON object with all seven requested fields. Keep short_description to one short sentence; include at most 3 concise visible_observations; transcribe at most 5 clearly readable text entries in readable_text and use an empty array if none are readable; keep educational_explanation to one short explanation; include at most 3 concise key_facts; include at most 3 concise uncertainty notes in uncertainties and use an empty array if none apply; set confidence to low, medium, or high.';
    $payload = json_encode([
        'model' => ECHO_OLLAMA_VISION_MODEL,
        'prompt' => $prompt,
        'images' => [$imageBase64],
        'format' => $schema,
        'stream' => false,
        'keep_alive' => '5m',
        'options' => ['temperature' => 0.1, 'num_predict' => 500],
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if (!is_string($payload)) {
        throw new EchoOllamaVisionException('Could not prepare the local image-analysis request.', 500);
    }
    return $payload;
}

/** Send one image only to the fixed loopback Ollama service. */
function echo_ollama_vision_generate(string $imagePath): array
{
    if (!function_exists('curl_init')) {
        throw new EchoOllamaVisionException('Local image analysis requires PHP cURL support.', 503);
    }
    $bytes = @file_get_contents($imagePath);
    if (!is_string($bytes) || $bytes === '' || strlen($bytes) > ECHO_OLLAMA_VISION_MAX_NORMALIZED_BYTES) {
        throw new EchoOllamaVisionException('The prepared image is unavailable or exceeds its safe size.', 500);
    }
    $payload = echo_ollama_vision_build_payload(base64_encode($bytes));
    unset($bytes);

    $handle = curl_init(ECHO_OLLAMA_VISION_URL);
    if ($handle === false) {
        throw new EchoOllamaVisionException('The local Ollama service is unavailable. Please retry.', 503);
    }
    $responseBody = '';
    $responseTooLarge = false;
    $optionsConfigured = curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_WRITEFUNCTION => static function ($curlHandle, string $chunk) use (&$responseBody, &$responseTooLarge): int {
            $chunkLength = strlen($chunk);
            if ($chunkLength > ECHO_OLLAMA_VISION_MAX_RESPONSE_BYTES - strlen($responseBody)) {
                $responseTooLarge = true;
                return 0;
            }
            $responseBody .= $chunk;
            return $chunkLength;
        },
        CURLOPT_CONNECTTIMEOUT => ECHO_OLLAMA_VISION_CONNECT_TIMEOUT_SECONDS,
        CURLOPT_TIMEOUT => ECHO_OLLAMA_VISION_TIMEOUT_SECONDS,
        CURLOPT_MAXREDIRS => 0,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP,
        CURLOPT_PROXY => '',
        CURLOPT_NOSIGNAL => true,
    ]);
    if (!$optionsConfigured) {
        curl_close($handle);
        unset($payload);
        throw new EchoOllamaVisionException('The local Ollama request could not be configured safely.', 503);
    }
    $requestSucceeded = curl_exec($handle);
    $status = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
    $curlError = curl_errno($handle);
    curl_close($handle);
    unset($payload);

    if ($responseTooLarge) {
        throw new EchoOllamaVisionException('The local Ollama service returned too much data.', 502);
    }
    if ($requestSucceeded === false || $curlError !== 0) {
        if ($curlError === CURLE_OPERATION_TIMEDOUT) {
            throw new EchoOllamaVisionException('Local image analysis timed out. It is safe to retry.', 504);
        }
        if ($curlError === CURLE_COULDNT_CONNECT || $curlError === CURLE_COULDNT_RESOLVE_HOST) {
            throw new EchoOllamaVisionException('The local Ollama service could not be reached. Please retry.', 503);
        }
        throw new EchoOllamaVisionException('Local image analysis could not be completed. Please retry.', 502);
    }
    if ($status < 200 || $status >= 300) {
        throw new EchoOllamaVisionException(
            $status >= 500 ? 'The local Ollama service could not complete image analysis.' : 'The local Ollama service rejected the image-analysis request.',
            $status >= 500 ? 503 : 502
        );
    }
    if ($responseBody === '') {
        throw new EchoOllamaVisionException('The local Ollama service returned an empty response.', 502);
    }
    return echo_ollama_vision_parse_response($responseBody);
}

/** Validate Ollama's envelope and the structured educational-analysis result. */
function echo_ollama_vision_parse_response(string $body): array
{
    try {
        $outer = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new EchoOllamaVisionException('The local Ollama service returned malformed JSON.', 502);
    }
    if (!is_array($outer) || isset($outer['error']) || ($outer['done'] ?? null) !== true
        || !is_string($outer['response'] ?? null) || trim($outer['response']) === ''
        || strlen($outer['response']) > 30000 || ($outer['done_reason'] ?? null) === 'length'
    ) {
        throw new EchoOllamaVisionException('The local Ollama service returned an incomplete analysis.', 502);
    }

    try {
        $decoded = json_decode(trim($outer['response']), false, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new EchoOllamaVisionException('The local Ollama service returned an invalid analysis format.', 502);
    }
    if (!$decoded instanceof stdClass) {
        throw new EchoOllamaVisionException('The local Ollama service returned an invalid analysis format.', 502);
    }

    $expected = [
        'short_description', 'visible_observations', 'readable_text',
        'educational_explanation', 'key_facts', 'uncertainties', 'confidence',
    ];
    $result = get_object_vars($decoded);
    if (count($result) !== count($expected) || array_diff(array_keys($result), $expected) !== []) {
        throw new EchoOllamaVisionException('The local Ollama service returned an incomplete analysis.', 502);
    }

    $result['short_description'] = echo_ollama_vision_validate_string($result['short_description'] ?? null, 400);
    $result['educational_explanation'] = echo_ollama_vision_validate_string($result['educational_explanation'] ?? null, 1500);
    $result['visible_observations'] = echo_ollama_vision_validate_list($result['visible_observations'] ?? null, 1, 8, 300);
    $result['readable_text'] = echo_ollama_vision_validate_list($result['readable_text'] ?? null, 0, 12, 250);
    $result['key_facts'] = echo_ollama_vision_validate_list($result['key_facts'] ?? null, 1, 6, 300);
    $result['uncertainties'] = echo_ollama_vision_validate_list($result['uncertainties'] ?? null, 0, 6, 300);
    if (!is_string($result['confidence'] ?? null) || !in_array($result['confidence'], ['low', 'medium', 'high'], true)) {
        throw new EchoOllamaVisionException('The local Ollama service returned an invalid confidence value.', 502);
    }
    return $result;
}

function echo_ollama_vision_validate_string(mixed $value, int $maxLength): string
{
    if (!is_string($value)) {
        throw new EchoOllamaVisionException('The local Ollama service returned an invalid analysis field.', 502);
    }
    $value = trim($value);
    if ($value === '' || mb_strlen($value, 'UTF-8') > $maxLength) {
        throw new EchoOllamaVisionException('The local Ollama service returned an incomplete analysis field.', 502);
    }
    return $value;
}

function echo_ollama_vision_validate_list(mixed $value, int $minimum, int $maximum, int $itemMaxLength): array
{
    if (!is_array($value) || !array_is_list($value) || count($value) < $minimum || count($value) > $maximum) {
        throw new EchoOllamaVisionException('The local Ollama service returned an invalid analysis list.', 502);
    }
    $items = [];
    foreach ($value as $item) {
        $items[] = echo_ollama_vision_validate_string($item, $itemMaxLength);
    }
    return $items;
}

/** Remove only the normalized file and directory created for this request. */
function echo_ollama_vision_cleanup(?string $directory): void
{
    if (!is_string($directory) || $directory === '' || is_link($directory)) {
        return;
    }
    $base = realpath(sys_get_temp_dir());
    $resolved = realpath($directory);
    if ($base === false || $resolved === false || dirname($resolved) !== $base
        || !str_starts_with(basename($resolved), 'echo-photo-intelligence-')
    ) {
        return;
    }
    $image = $resolved . DIRECTORY_SEPARATOR . 'normalized.png';
    if (is_file($image) || is_link($image)) {
        @unlink($image);
    }
    @rmdir($resolved);
}
