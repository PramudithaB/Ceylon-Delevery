<?php

namespace Tests\Unit;

use App\Services\Orders\CityMatcher;
use App\Support\SriLankaCities;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CityMatcherTest extends TestCase
{
    public static function confident(): array
    {
        return [
            'town at the end' => ['No 5, Main Street, Kadawatha', 'Kadawatha'],
            'hyphenated name' => ['22/1 Church Lane, Ja-Ela', 'Ja Ela'],
            'street named after a town' => ['No 12, Galle Road, Colombo 03', 'Colombo 03'],
            'Kandy Road is a street' => ['45/2 Kandy Road, Kadawatha', 'Kadawatha'],
            'postal area spelling' => ['12 Temple Rd, Borella, Colombo 8', 'Colombo 08'],
            'short form' => ['Flat 4, Col 7', 'Colombo 07'],
            'line breaks instead of commas' => ["No 4\nPeradeniya Road\nKandy", 'Kandy'],
            'no commas' => ['23 Lake Rd Nugegoda', 'Nugegoda'],
            'case and "town"' => ['MAIN ST, WELIGAMA TOWN', 'Weligama'],
            'two-word town' => ['Lake view, Nuwara Eliya', 'Nuwara Eliya'],
            'other spelling' => ['No 9, Mahanuwara', 'Kandy'],
            'last part is just the town' => ['Near Galle bus stand, Matara', 'Matara'],
        ];
    }

    #[DataProvider('confident')]
    public function test_it_finds_the_city_when_it_is_clear(string $address, string $city): void
    {
        $this->assertSame($city, (new CityMatcher)->match($address)['city']);
    }

    public static function ambiguous(): array
    {
        return [
            'no town at all' => ['No 7, Station Road', []],
            'empty' => ['', []],
            'several towns, none on its own' => ['Galle Kandy Matara', ['Galle', 'Kandy', 'Matara']],
            'two towns in the last part' => ['No 3, Colombo Negombo', ['Colombo', 'Negombo']],
            'Sinhala script' => ['නො 5, ප්‍රධාන වීදිය', []],
        ];
    }

    #[DataProvider('ambiguous')]
    public function test_it_does_not_guess_when_the_address_is_unclear(string $address, array $candidates): void
    {
        $match = (new CityMatcher)->match($address);

        $this->assertNull($match['city']);
        $this->assertEqualsCanonicalizing($candidates, $match['candidates'], 'Possible towns are offered to choose from');
    }

    public function test_the_district_comes_with_the_city(): void
    {
        $this->assertSame('Gampaha', (new CityMatcher)->match('Kiribathgoda')['district']);
    }

    public function test_the_city_list_has_no_duplicates_and_aliases_point_to_listed_towns(): void
    {
        $names = SriLankaCities::names();

        $this->assertSame(count($names), count(array_unique(array_map('mb_strtolower', $names))));
        $this->assertGreaterThan(500, count($names));
        foreach (SriLankaCities::ALIASES as $alias => $town) {
            $this->assertContains($town, $names, "Alias {$alias} points to an unlisted town");
        }
        $this->assertSame('Ja Ela', SriLankaCities::canonical('JA-ELA'));
        $this->assertNull(SriLankaCities::canonical('Atlantis'));
    }
}
