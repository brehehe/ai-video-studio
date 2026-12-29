<?php

namespace App\Services\Kriukarta;

class SubtitleBuilder
{
    /**
     * @return array<int,array{text:string,start:float,end:float}>
     */
    public function words(string $display, float $offsetSec, float $duration, ?array $alignment = null): array
    {
        $tokens = preg_split('/\s+/u', trim($display), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (! $tokens) {
            return [];
        }
        $tokens = array_values(array_filter($tokens, fn ($t) => $t !== ''));
        $loaded = [];
        $usingAlignment = false;
        $aligned = null;
        if (is_array($alignment) && isset($alignment['characters'], $alignment['character_start_times_seconds'], $alignment['character_end_times_seconds'])
            && count($alignment['characters']) === count($alignment['character_start_times_seconds'])
            && count($alignment['characters']) === count($alignment['character_end_times_seconds'])
            && count($alignment['characters']) > 0) {
            $joined = implode('', $alignment['characters']);
            $plainDisplay = preg_replace('/\s+/u', ' ', trim($display));
            if ($plainDisplay === $joined || str_replace(' ', '', $plainDisplay) === str_replace(' ', '', $joined)) {
                $usingAlignment = true;
                $aligned = $alignment;
            }
        }
        if ($usingAlignment) {
            $joined = implode('', $aligned['characters']);
            $cursor = 0;
            foreach ($tokens as $token) {
                $pos = mb_strpos($joined, $token, $cursor);
                if ($pos === false) {
                    $usingAlignment = false;
                    break;
                }
                $len = mb_strlen($token);
                $start = (float) $aligned['character_start_times_seconds'][$pos];
                $end = (float) $aligned['character_end_times_seconds'][$pos + $len - 1];
                $loaded[] = ['text' => $token, 'start' => $offsetSec + max(0, min($duration, $start)), 'end' => $offsetSec + max(0, min($duration, max($start, $end)))];
                $cursor = $pos + $len;
            }
        }
        if (! $usingAlignment) {
            $weights = [];
            $total = 0.0;
            foreach ($tokens as $token) {
                $letters = preg_replace('/[^\p{L}\p{N}]/u', '', $token) ?? $token;
                $w = max(1, mb_strlen($letters)) + (preg_match('/[,.;:!?…]$/u', $token) ? 1.6 : 0.0);
                $weights[] = $w;
                $total += $w;
            }
            $cursor = 0.0;
            foreach ($tokens as $i => $token) {
                $start = $offsetSec + ($cursor / max($total, 0.001)) * $duration;
                $cursor += $weights[$i];
                $end = $offsetSec + ($cursor / max($total, 0.001)) * $duration;
                $loaded[] = ['text' => $token, 'start' => round($start, 4), 'end' => round($end, 4)];
            }
        }
        // monotonic + clamp
        $prev = $offsetSec;
        foreach ($loaded as &$w) {
            $w['start'] = max($w['start'], $prev);
            $w['end'] = max($w['end'], $w['start'] + 0.04);
            $w['start'] = round($w['start'], 4);
            $w['end'] = round($w['end'], 4);
            $prev = $w['end'];
        }
        unset($w);

        return $loaded;
    }

    /**
     * @param array<int,array{text:string,start:float,end:float}> $words
     * @return array<int,array{segment_seq:int,start:float,end:float,lines:array<int,string>,words:array<int,string>}>
     */
    public function cards(int $segmentSeq, array $words, float $segmentStart, float $segmentEnd): array
    {
        if (! $words) {
            return [];
        }
        $groups = [];
        $current = [];
        $currentChars = 0;
        $clause = [' ', ','];
        foreach ($words as $word) {
            $len = mb_strlen($word['text']) + 1;
            $tooLong = count($current) >= 7 || ($current && $currentChars + $len > 34);
            if ($tooLong) {
                $groups[] = $current;
                $current = [];
                $currentChars = 0;
            }
            $current[] = $word;
            $currentChars += $len;
            $endsClause = (bool) preg_match('/[.,;:!?…]$/u', $word['text']);
            if ($endsClause && count($current) >= 3) {
                $groups[] = $current;
                $current = [];
                $currentChars = 0;
            }
        }
        if ($current) {
            $groups[] = $current;
        }
        $cues = [];
        $prevEnd = $segmentStart;
        foreach ($groups as $gi => $g) {
            $text = implode(' ', array_column($g, 'text'));
            $lines = $this->splitTwoLines($text);
            $start = max($prevEnd, $g[0]['start']);
            $end = $gi === count($groups) - 1 ? max($g[count($g) - 1]['end'], $segmentEnd) : $g[count($g) - 1]['end'];
            $end = max($start + 0.08, min($segmentEnd, $end));
            if ($gi < count($groups) - 1) {
                $nextStart = $groups[$gi + 1][0]['start'] ?? $end;
                $end = max($start + 0.05, min($end, $nextStart));
            }
            $cues[] = [
                'segment_seq' => $segmentSeq,
                'start' => round($start, 4),
                'end' => round($end, 4),
                'lines' => $lines,
                'words' => array_column($g, 'text'),
            ];
            $prevEnd = $end;
        }

        return $cues;
    }

    /** @return array<int,string> */
    public function splitTwoLines(string $text): array
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        if (mb_strlen($text) <= 22) {
            return [$text];
        }
        $words = explode(' ', $text);
        if (count($words) === 1) {
            return [$text];
        }
        $best = 1;
        $bestDiff = PHP_INT_MAX;
        for ($i = 1; $i < count($words); $i++) {
            $l1 = implode(' ', array_slice($words, 0, $i));
            $l2 = implode(' ', array_slice($words, $i));
            if (mb_strlen($l1) > 30 || mb_strlen($l2) > 30) {
                continue;
            }
            $diff = abs(mb_strlen($l1) - mb_strlen($l2));
            if ($diff < $bestDiff) {
                $bestDiff = $diff;
                $best = $i;
            }
        }

        return [implode(' ', array_slice($words, 0, $best)), implode(' ', array_slice($words, $best))];
    }

    public function srt(array $cues): string
    {
        $out = [];
        foreach ($cues as $i => $cue) {
            $out[] = ($i + 1)."\n".$this->clock($cue['start']).' --> '.$this->clock($cue['end'])."\n".implode("\n", $cue['lines']);
        }

        return implode("\n\n", $out)."\n";
    }

    public function clock(float $seconds): string
    {
        $ms = max(0, (int) round($seconds * 1000));
        $h = intdiv($ms, 3_600_000);
        $ms %= 3_600_000;
        $m = intdiv($ms, 60_000);
        $ms %= 60_000;
        $s = intdiv($ms, 1000);
        $rem = $ms % 1000;

        return sprintf('%02d:%02d:%02d,%03d', $h, $m, $s, $rem);
    }
}
