<?php

namespace App\Services\Orders;

use App\Support\SriLankaCities;

/**
 * Finds the city or town in a Sri Lankan delivery address.
 *
 * It only answers when it is confident; otherwise `city` is null and the possible
 * towns are returned as `candidates` for the Admin to choose from. Rules:
 *
 * - Town names are matched as whole words ("Ja-Ela" = "Ja Ela"); listed other spellings count too.
 * - A name used as a street ("Galle Road", "Kandy Rd", "Negombo Mawatha") is not the town.
 * - A shorter name inside a longer match is ignored ("Colombo" in "Colombo 07").
 * - One town found: that town.
 * - Several towns: the town wins only if the last comma-separated part that names a town
 *   is just that town (e.g. "…, Borella, Colombo 08" → Colombo 08). Anything else is ambiguous.
 */
class CityMatcher
{
    private const STREET_WORDS = 'road|rd|street|st|mawatha|mw|mawata|lane|ln|avenue|ave|place|pl|terrace|drive|para|patumaga|handiya|bypass';

    /** Words that may sit next to a town name in its own address part without making it ambiguous. */
    private const FILLER_WORDS = ['town', 'city', 'district', 'dist', 'junction', 'jn', 'sri', 'lanka', 'srilanka', 'post', 'po', 'west', 'east', 'north', 'south', 'central', 'new', 'old', 'and'];

    /** @return array{city: ?string, district: ?string, candidates: list<string>} */
    public function match(?string $address): array
    {
        $none = ['city' => null, 'district' => null, 'candidates' => []];
        if ($address === null || trim($address) === '') {
            return $none;
        }

        // Keep comma/line breaks as part separators, normalise everything else.
        $parts = preg_split('/[,\n\r;\/]+/u', $address);
        $parts = array_values(array_filter(array_map(fn ($p) => SriLankaCities::key($p), $parts), fn ($p) => $p !== ''));
        if ($parts === []) {
            return $none;
        }

        $found = []; // list of [city, partIndex, start, end, phraseLength]
        foreach ($parts as $pi => $part) {
            foreach ($this->matchesIn($part) as [$city, $start, $end]) {
                $found[] = [$city, $pi, $start, $end];
            }
        }

        // Drop names inside longer matches in the same part.
        $found = array_values(array_filter($found, function ($m) use ($found) {
            foreach ($found as $o) {
                if ($o !== $m && $o[1] === $m[1] && $o[2] <= $m[2] && $o[3] >= $m[3] && ($o[3] - $o[2]) > ($m[3] - $m[2])) {
                    return false;
                }
            }

            return true;
        }));

        $cities = array_values(array_unique(array_column($found, 0)));
        if ($cities === []) {
            return $none;
        }

        if (count($cities) === 1) {
            return $this->answer($cities[0], $cities);
        }

        // Several towns: decide only when the last part naming a town is just that town.
        $lastPart = max(array_column($found, 1));
        $inLast = array_values(array_unique(array_column(array_filter($found, fn ($m) => $m[1] === $lastPart), 0)));

        if (count($inLast) === 1 && $this->isJustTheTown($parts[$lastPart], $found, $lastPart)) {
            return $this->answer($inLast[0], $cities);
        }

        return ['city' => null, 'district' => null, 'candidates' => $cities];
    }

    /**
     * @param  list<?string>  $addresses  key => address
     * @return array<array-key, array{city: ?string, district: ?string, candidates: list<string>}>
     */
    public function matchMany(array $addresses): array
    {
        return array_map(fn ($a) => $this->match(is_string($a) ? $a : null), $addresses);
    }

    // Internals

    /** @return list<array{0:string,1:int,2:int}> [city, start, end] character offsets in $part */
    private function matchesIn(string $part): array
    {
        $words = explode(' ', $part);
        $count = count($words);
        $lookup = SriLankaCities::lookup();
        $out = [];

        // Offsets of each word, so overlap can be compared.
        $offsets = [];
        $pos = 0;
        foreach ($words as $w) {
            $offsets[] = $pos;
            $pos += mb_strlen($w) + 1;
        }

        for ($i = 0; $i < $count; $i++) {
            // Longest phrase first (town names are at most 4 words).
            for ($len = min(4, $count - $i); $len >= 1; $len--) {
                $phrase = implode(' ', array_slice($words, $i, $len));
                if (! isset($lookup[$phrase])) {
                    continue;
                }

                $next = $words[$i + $len] ?? null;
                if ($next !== null && preg_match('/^('.self::STREET_WORDS.')$/', $next)) {
                    continue; // "Galle Road" is a street, not Galle
                }

                $out[] = [$lookup[$phrase], $offsets[$i], $offsets[$i] + mb_strlen($phrase)];
            }
        }

        return $out;
    }

    private function isJustTheTown(string $part, array $found, int $partIndex): bool
    {
        $rest = $part;
        foreach (array_filter($found, fn ($m) => $m[1] === $partIndex) as $m) {
            $rest = str_replace(mb_substr($part, $m[2], $m[3] - $m[2]), ' ', $rest);
        }

        foreach (explode(' ', trim(preg_replace('/\s+/', ' ', $rest))) as $word) {
            if ($word !== '' && ! in_array($word, self::FILLER_WORDS, true) && ! preg_match('/^\d{5}$/', $word)) {
                return false; // something else is written there too
            }
        }

        return true;
    }

    private function answer(string $city, array $candidates): array
    {
        return ['city' => $city, 'district' => SriLankaCities::districts()[$city] ?? null, 'candidates' => $candidates];
    }
}
