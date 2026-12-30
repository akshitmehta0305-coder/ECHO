<?php

/** Fast, deterministic extractive summarization using a frequency map and stable top-k ranking. */
final class EchoExtractiveSummarizer
{
    private const STOP_WORDS = 'a an the and or but if then else of in on at to for from by with is am are was were be been being it this that these those as do does did have has had not no can could should would will may might must i we you he she they them their our your my his her';

    public static function summarize(string $text, string $length = 'standard'): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $parts = preg_split('/(?<=[.!?])\s+|\n+/u', $text) ?: [];
        $sentences = [];
        foreach ($parts as $part) {
            $sentence = trim($part);
            if (mb_strlen($sentence, 'UTF-8') > 25) {
                $sentences[] = $sentence;
            }
        }
        if ($sentences === []) {
            return 'No meaningful text was available for summarization.';
        }

        $length = in_array($length, ['short', 'standard', 'detailed'], true) ? $length : 'standard';
        $sentenceCount = count($sentences);
        if ($length === 'standard' && $sentenceCount <= 8) {
            return implode("\n\n", $sentences);
        }
        if ($length === 'detailed' && $sentenceCount <= 16) {
            return implode("\n\n", $sentences);
        }

        $stopWords = array_fill_keys(preg_split('/\s+/', self::STOP_WORDS) ?: [], true);
        $wordsBySentence = [];
        $frequencies = [];
        foreach ($sentences as $sentence) {
            preg_match_all('/[^\W_]+/u', mb_strtolower($sentence, 'UTF-8'), $matches);
            $words = array_values(array_filter(
                $matches[0] ?? [],
                static fn(string $word): bool => mb_strlen($word, 'UTF-8') > 2 && !isset($stopWords[$word])
            ));
            $wordsBySentence[] = $words;
            foreach ($words as $word) {
                $frequencies[$word] = ($frequencies[$word] ?? 0) + 1;
            }
        }

        $maxFrequency = max($frequencies ?: [1]);
        $scored = [];
        foreach ($sentences as $index => $sentence) {
            $words = $wordsBySentence[$index];
            $score = 0.0;
            if ($words !== []) {
                foreach ($words as $word) {
                    $score += $frequencies[$word] / $maxFrequency;
                }
                $score /= count($words);
            }
            if (preg_match('/\b(summary|conclusion|important|objective|result|purpose|definition|requirements|penalty|must|shall|introduction|advantages|disadvantages|findings|recommendations)\b/iu', $sentence)) {
                $score += 0.25;
            }
            if (preg_match('/\d/u', $sentence)) {
                $score += 0.10;
            }
            if (count($words) < 5) {
                $score *= 0.5;
            }
            $scored[] = ['score' => $score, 'index' => $index, 'sentence' => $sentence];
        }

        $targetCount = match ($length) {
            'short' => min($sentenceCount, max(2, (int)ceil($sentenceCount / 10))),
            'detailed' => min($sentenceCount, max(12, (int)ceil($sentenceCount / 2))),
            default => min($sentenceCount, max(8, (int)ceil($sentenceCount / 4))),
        };
        usort($scored, static fn(array $left, array $right): int => $right['score'] <=> $left['score'] ?: $left['index'] <=> $right['index']);
        $selected = array_slice($scored, 0, $targetCount);
        usort($selected, static fn(array $left, array $right): int => $left['index'] <=> $right['index']);
        return implode("\n\n", array_column($selected, 'sentence'));
    }
}

/** Backward-compatible function used by the summary endpoint and existing tests. */
function echo_summary_make_summary(string $text, string $length = 'standard'): string
{
    return EchoExtractiveSummarizer::summarize($text, $length);
}

const ECHO_SUMMARY_BLOCKS_PREFIX = "[[ECHO_SUMMARY_BLOCKS_V1]]\n";

/** Store both visible blocks in the existing summary column without a schema change. */
function echo_summary_encode_blocks(string $summary, string $conclusion): string
{
    $summary = trim($summary);
    $conclusion = trim($conclusion);
    do {
        $json = json_encode(
            ['summary' => $summary, 'conclusion' => $conclusion],
            JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );
        if (!is_string($json)) {
            throw new RuntimeException('Could not prepare the saved summary sections.');
        }
        $stored = ECHO_SUMMARY_BLOCKS_PREFIX . $json;
        if (strlen($stored) <= 60000) {
            return $stored;
        }
        $overflow = strlen($stored) - 60000;
        if ($summary !== '') {
            $summary = mb_strcut($summary, 0, max(0, strlen($summary) - max(512, $overflow)), 'UTF-8');
        } elseif ($conclusion !== '') {
            $conclusion = mb_strcut($conclusion, 0, max(0, strlen($conclusion) - max(512, $overflow)), 'UTF-8');
        } else {
            throw new RuntimeException('The saved summary sections exceed ECHO storage limits.');
        }
    } while (true);
}

/** Read the versioned blocks; older plain summaries are shown as conclusions. */
function echo_summary_decode_blocks(string $stored): array
{
    $stored = trim($stored);
    if (!str_starts_with($stored, ECHO_SUMMARY_BLOCKS_PREFIX)) {
        return ['summary' => '', 'conclusion' => $stored];
    }
    $decoded = json_decode(substr($stored, strlen(ECHO_SUMMARY_BLOCKS_PREFIX)), true);
    if (!is_array($decoded) || !is_string($decoded['summary'] ?? null) || !is_string($decoded['conclusion'] ?? null)) {
        return ['summary' => '', 'conclusion' => $stored];
    }
    return ['summary' => trim($decoded['summary']), 'conclusion' => trim($decoded['conclusion'])];
}

/** Select up to two question-relevant sentences while always retaining evidence from each non-empty saved block. */
function echo_summary_block_passages(string $text, string $question, string $source): array
{
    $sentences = array_values(array_filter(array_map('trim', preg_split('/(?<=[.!?])\s+|\R+/u', trim($text)) ?: []), static fn(string $s): bool => $s !== ''));
    if ($sentences === []) return [];
    preg_match_all('/[\p{L}\p{N}]{3,}/u', mb_strtolower($question, 'UTF-8'), $matches);
    $terms = array_values(array_unique($matches[0] ?? []));
    $ranked = [];
    foreach ($sentences as $index => $sentence) {
        $lower = mb_strtolower($sentence, 'UTF-8');
        $score = 0;
        foreach ($terms as $term) if (mb_strpos($lower, $term, 0, 'UTF-8') !== false) $score++;
        $ranked[] = ['index' => $index, 'score' => $score, 'text' => $sentence];
    }
    usort($ranked, static fn(array $a, array $b): int => $b['score'] <=> $a['score'] ?: $a['index'] <=> $b['index']);
    $selected = array_slice($ranked, 0, min(2, count($ranked)));
    usort($selected, static fn(array $a, array $b): int => $a['index'] <=> $b['index']);
    $excerpt = mb_strcut(implode(' ', array_column($selected, 'text')), 0, 1800, 'UTF-8');
    return $excerpt === '' ? [] : [['source' => $source, 'text' => $excerpt]];
}
