<?php

/** Parse one HTTP byte range. Returns false for an invalid or unsupported range. */
function echo_parse_byte_range(?string $header, int $size): array|false
{
    if ($size < 0) {
        return false;
    }
    if ($header === null) {
        return ['start' => 0, 'end' => $size - 1];
    }
    if ($size === 0 || !preg_match('/^bytes=(\d*)-(\d*)$/', trim($header), $matches) || ($matches[1] === '' && $matches[2] === '')) {
        return false;
    }

    if ($matches[1] === '') {
        $suffix = (int)$matches[2];
        if ($suffix < 1) {
            return false;
        }
        $start = max(0, $size - $suffix);
        return ['start' => $start, 'end' => $size - 1];
    }

    $start = (int)$matches[1];
    if ($start >= $size) {
        return false;
    }
    $end = $matches[2] === '' ? $size - 1 : min((int)$matches[2], $size - 1);
    if ($end < $start) {
        return false;
    }
    return ['start' => $start, 'end' => $end];
}
