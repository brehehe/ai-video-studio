<?php

namespace App\Services\Kriukarta;

use RuntimeException;

class ScriptSegmenter
{
    private CharacterResolver $resolver;

    public function __construct(?CharacterResolver $resolver = null)
    {
        $this->resolver = $resolver ?? app(CharacterResolver::class);
    }

    /**
     * @return array<int,array{source_start:int,source_end:int,raw_text:string,display_text:string,spoken_text:string,type:string,speaker:int,confidence:float,speaker_label:?string}>
     */
    public function segment(string $narrativeNfc): array
    {
        $text = $narrativeNfc;
        $rawChunks = $this->chunks($text);
        $expanded = [];
        foreach ($rawChunks as $chunk) {
            foreach ($this->splitLong($chunk) as $piece) {
                $expanded[] = $piece;
            }
        }
        $segments = [];
        foreach ($expanded as $i => $chunk) {
            $raw = $chunk['raw_text'];
            $trimmed = trim($raw);
            if ($trimmed === '') {
                continue;
            }
            $lead = strlen($raw) - strlen(ltrim($raw));
            $segStart = $chunk['start'] + $lead;
            $segEnd = $segStart + strlen($trimmed);
            $type = 'narration';
            $contentRaw = $trimmed;
            $speakerLabel = null;
            $explicitSpeaker = null;
            // explicit prefix "Nala: ..." or 'Nala: "..."'
            if (preg_match('/^([\p{L}][\p{L} .\'\-]{1,32}):\s*(.+)$/us', $trimmed, $m)) {
                $label = trim($m[1]);
                $resolved = $this->resolver->bestSupportForLabel($label);
                if ($resolved !== -1) {
                    $type = 'dialogue';
                    $explicitSpeaker = $resolved;
                    $speakerLabel = $label;
                    $contentRaw = trim($m[2]);
                }
            }
            $isQuote = $this->isQuoted($contentRaw);
            if ($isQuote) {
                $type = 'dialogue';
                $contentRaw = $this->stripQuotes($contentRaw);
            }
            $display = trim($contentRaw);
            if ($display === '') {
                continue;
            }
            $spoken = Pronunciation::apply($display);
            if ($spoken === '') {
                $spoken = $display;
            }
            $segments[] = [
                'source_start' => $segStart,
                'source_end' => $segEnd,
                'raw_text' => $trimmed,
                'display_text' => $display,
                'spoken_text' => $spoken,
                'type' => $type,
                'action_hint' => null,
                'speaker' => -1,
                'confidence' => $type === 'dialogue' ? 1.0 : 1.0,
                'speaker_label' => $speakerLabel,
                'explicit_speaker' => $explicitSpeaker,
                'is_quote' => $isQuote,
            ];
        }
        // Merge short attribution/action narration into the following quoted dialogue so it
        // becomes acting metadata instead of spoken narration (e.g. "Nala bertanya, ...").
        $actionVerbs = '/\b(bertanya|berkata|berpesan|tersenyum|tertawa|menatap|menunjuk|mengangguk|menghela|menoleh|berteriak|membalas|menjawab|mendesis|menggerutu|berbisik|melirik|terkejut|kaget|duduk|berdiri|bangun|mengangkat|menyela|memotong|menghampiri|menyapa|berseru|mengusap|menarik|mendorong|menyeret)\b/iu';
        $merged = [];
        $count = count($segments);
        for ($i = 0; $i < $count; $i++) {
            $cur = $segments[$i];
            $next = $segments[$i + 1] ?? null;
            $isAttribution = $cur['type'] === 'narration'
                && $cur['explicit_speaker'] === null
                && empty($cur['is_quote'])
                && $next !== null
                && ! empty($next['is_quote'])
                && mb_strlen($cur['raw_text']) <= 110
                && preg_match($actionVerbs, $cur['raw_text']);
            if ($isAttribution) {
                $next['raw_text'] = $cur['raw_text'].' '.$next['raw_text'];
                $next['source_start'] = $cur['source_start'];
                $next['type'] = 'dialogue';
                $next['action_hint'] = trim($cur['display_text']);
                $next['display_text'] = $next['display_text'];
                $next['spoken_text'] = Pronunciation::apply($next['display_text']);
                $merged[] = $next;
                $i++;
                continue;
            }
            $merged[] = $cur;
        }
        $segments = $merged;

        // speaker attribution pass
        $lastMentioned = null;
        $lastSpeaker = -1;
        foreach ($segments as $i => &$seg) {
            if ($seg['explicit_speaker'] !== null) {
                $seg['speaker'] = $seg['explicit_speaker'];
                $seg['confidence'] = 1.0;
                $lastSpeaker = $seg['speaker'];
            } elseif ($seg['is_quote']) {
                $candidate = null;
                if (! empty($seg['action_hint'])) {
                    $mentions = $this->resolver->mentioned($seg['action_hint']);
                    $candidate = $mentions[0] ?? null;
                }
                if ($candidate === null) {
                    $candidate = $lastMentioned;
                }
                if ($candidate === null) {
                    // look ahead at immediate next narration for attribution
                    $next = $segments[$i + 1] ?? null;
                    if ($next && $next['type'] === 'narration') {
                        $mentions = $this->resolver->mentioned($next['raw_text']);
                        $candidate = $mentions[0] ?? null;
                    }
                }
                if ($candidate !== null && $candidate < 25) {
                    $seg['speaker'] = $candidate;
                    $seg['confidence'] = ! empty($seg['action_hint']) ? 0.9 : 0.85;
                } else {
                    $seg['speaker'] = -1;
                    $seg['confidence'] = 0.5;
                }
                $lastSpeaker = $seg['speaker'];
            } else {
                $mentions = $this->resolver->mentioned($seg['raw_text']);
                if ($mentions) {
                    $lastMentioned = $mentions[0];
                }
                $seg['speaker'] = -1;
                $seg['confidence'] = 1.0;
            }
            unset($seg['explicit_speaker'], $seg['is_quote']);
        }
        unset($seg);

        return $segments;
    }

    private function isQuoted(string $s): bool
    {
        return (bool) preg_match('/^[“"].*[”"]$/us', trim($s));
    }

    private function stripQuotes(string $s): string
    {
        $s = trim($s);
        if (str_starts_with($s, '“') && str_ends_with($s, '”')) {
            return trim(mb_substr($s, 1, -1));
        }
        if (str_starts_with($s, '"') && str_ends_with($s, '"')) {
            return trim(mb_substr($s, 1, -1));
        }

        return trim($s, "“”\"");
    }

    /** @return array<int,array{start:int,raw_text:string}> */
    private function chunks(string $text): array
    {
        $out = [];
        $pattern = '/[“][^”]*[”]|"[^"]*"|[^“”"\n]+|\n+/u';
        if (! preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE)) {
            return [['start' => 0, 'raw_text' => $text]];
        }
        foreach ($matches[0] as [$piece, $offset]) {
            if (trim($piece) === '') {
                continue;
            }
            if (preg_match('/^[“"].*[”"]$/us', trim($piece))) {
                $out[] = ['start' => $offset, 'raw_text' => $piece];

                continue;
            }
            // split sentences while preserving offsets
            $base = 0;
            $len = strlen($piece);
            $start = 0;
            while ($start < $len) {
                // find sentence end: punctuation followed by whitespace or end, but not decimal dot between digits
                $slice = substr($piece, $start);
                $endRel = null;
                if (preg_match('/[.!?…]+(?=\s|$)/u', $slice, $m, PREG_OFFSET_CAPTURE)) {
                    $endPos = $m[0][1] + strlen($m[0][0]);
                    // avoid splitting after common abbreviations (Pak, Bu, Bang, Mas, No, Jl, Dr, dll)
                    $before = substr($slice, 0, $m[0][1]);
                    if (! preg_match('/(?:^|\s)(?:Pak|Bu|Bang|Mas|Mbak|Kak|Dr|No|Jl|RT|RW)\.$/u', $before)) {
                        $endRel = $endPos;
                    } else {
                        // find next boundary
                        if (preg_match('/[.!?…]+(?=\s|$)/u', substr($slice, $endPos), $m2, PREG_OFFSET_CAPTURE)) {
                            $endRel = $endPos + $m2[0][1] + strlen($m2[0][0]);
                        }
                    }
                }
                if ($endRel === null) {
                    $pieceText = $slice;
                    if (trim($pieceText) !== '') {
                        $out[] = ['start' => $offset + $start, 'raw_text' => $pieceText];
                    }
                    break;
                }
                $pieceText = substr($slice, 0, $endRel);
                if (trim($pieceText) !== '') {
                    $out[] = ['start' => $offset + $start, 'raw_text' => $pieceText];
                }
                $start += $endRel;
                // skip whitespace at start of next sentence
                while ($start < $len && preg_match('/\s/u', $piece[$start])) {
                    $start++;
                }
            }
        }

        return $out;
    }

    /** @return array<int,array{start:int,raw_text:string}> */
    private function splitLong(array $chunk): array
    {
        $raw = $chunk['raw_text'];
        $trimmed = trim($raw);
        if (mb_strlen($trimmed) <= 106 && ! (mb_strlen($trimmed) > 54 && preg_match('/[,;]$/u', $trimmed))) {
            return [$chunk];
        }
        $out = [];
        $words = preg_split('/(\s+)/u', $raw, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        if ($words === false) {
            return [$chunk];
        }
        $buf = '';
        $bufStart = null;
        $cursor = 0;
        foreach ($words as $w) {
            if (trim($w) === '') {
                if ($buf !== '') {
                    $buf .= $w;
                }
                $cursor += strlen($w);
                continue;
            }
            if ($bufStart === null) {
                $bufStart = $cursor;
            }
            $next = $buf.$w;
            if ($buf !== '' && (mb_strlen(trim($next)) > 106 || (mb_strlen(trim($buf)) > 54 && preg_match('/[,;]$/u', trim($buf))))) {
                $out[] = ['start' => $chunk['start'] + $bufStart, 'raw_text' => rtrim($buf)];
                $buf = $w;
                $bufStart = $cursor;
            } else {
                $buf = $next;
            }
            $cursor += strlen($w);
        }
        if (trim($buf) !== '') {
            $out[] = ['start' => $chunk['start'] + (int) $bufStart, 'raw_text' => $buf];
        }

        return $out;
    }

    private function byteOffsetOfTrimmed(string $full, int $chunkStart, string $chunkRaw): int
    {
        $lead = strlen($chunkRaw) - strlen(ltrim($chunkRaw));
        // safe if leading whitespace is ASCII (our tokenizer treats unicode whitespace as part of non-quote content)
        return $chunkStart + $lead;
    }
}
