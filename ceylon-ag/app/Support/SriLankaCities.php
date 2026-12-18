<?php

namespace App\Support;

/**
 * Sri Lankan cities and towns used for City suggestions on Bulk Order Entry.
 *
 * Add a town to its district list to make it suggestable. Names are matched as whole
 * words, ignoring case, dots and hyphens ("Ja-Ela" = "Ja Ela"). ALIASES maps other
 * spellings to a listed name.
 */
final class SriLankaCities
{
    /** district => towns */
    public const BY_DISTRICT = [
        'Colombo' => [
            'Colombo 01', 'Colombo 02', 'Colombo 03', 'Colombo 04', 'Colombo 05', 'Colombo 06', 'Colombo 07', 'Colombo 08',
            'Colombo 09', 'Colombo 10', 'Colombo 11', 'Colombo 12', 'Colombo 13', 'Colombo 14', 'Colombo 15',
            'Colombo', 'Fort', 'Pettah', 'Kollupitiya', 'Bambalapitiya', 'Wellawatte', 'Havelock Town', 'Narahenpita', 'Kirulapone',
            'Cinnamon Gardens', 'Borella', 'Dematagoda', 'Maradana', 'Hulftsdorp', 'Kotahena', 'Grandpass', 'Mattakkuliya', 'Modara', 'Mutwal',
            'Dehiwala', 'Mount Lavinia', 'Ratmalana', 'Moratuwa', 'Angulana', 'Nugegoda', 'Kohuwala', 'Kalubowila', 'Pepiliyana', 'Gangodawila',
            'Maharagama', 'Kottawa', 'Pannipitiya', 'Rajagiriya', 'Battaramulla', 'Sri Jayawardenepura Kotte', 'Ethul Kotte', 'Pita Kotte',
            'Nawala', 'Koswatta', 'Thalawathugoda', 'Malabe', 'Kaduwela', 'Athurugiriya', 'Homagama', 'Godagama', 'Meegoda', 'Padukka',
            'Hanwella', 'Avissawella', 'Kolonnawa', 'Wellampitiya', 'Kotikawatta', 'Angoda', 'Mulleriyawa', 'Boralesgamuwa', 'Piliyandala',
            'Kesbewa', 'Bokundara', 'Mirihana', 'Delkanda', 'Wijerama', 'Udahamulla', 'Embuldeniya', 'Madiwela', 'Pelawatta', 'Hokandara',
            'Ranala', 'Kahathuduwa', 'Polgasowita', 'Kosgama', 'Puwakpitiya', 'Seethawaka', 'Hewagama',
        ],
        'Gampaha' => [
            'Gampaha', 'Negombo', 'Ja Ela', 'Wattala', 'Kelaniya', 'Peliyagoda', 'Kiribathgoda', 'Kadawatha', 'Ragama', 'Kandana',
            'Seeduwa', 'Katunayake', 'Minuwangoda', 'Divulapitiya', 'Mirigama', 'Nittambuwa', 'Veyangoda', 'Yakkala', 'Kirindiwela',
            'Ganemulla', 'Kochchikade', 'Dankotuwa', 'Hendala', 'Welisara', 'Mahara', 'Ekala', 'Biyagama', 'Delgoda', 'Dompe', 'Pugoda',
            'Kalagedihena', 'Imbulgoda', 'Batuwatta', 'Weliweriya', 'Makola', 'Sapugaskanda', 'Hunupitiya', 'Enderamulla', 'Mabole',
            'Uswetakeiyawa', 'Pamunugama', 'Kapuwatta', 'Andiambalama', 'Udugampola', 'Malwana', 'Radawana', 'Pallewela', 'Bemmulla',
            'Katana', 'Badalgama', 'Loluwagoda', 'Attanagalla', 'Kimbulapitiya', 'Thudella', 'Raddolugama', 'Heiyanthuduwa',
        ],
        'Kalutara' => [
            'Kalutara', 'Panadura', 'Horana', 'Beruwala', 'Aluthgama', 'Bandaragama', 'Wadduwa', 'Matugama', 'Agalawatta', 'Bulathsinhala',
            'Ingiriya', 'Dodangoda', 'Payagala', 'Maggona', 'Bentota', 'Moragahahena', 'Millaniya', 'Kalawellawa',
            'Pokunuwita', 'Gonapola', 'Keselwatta', 'Pinwatta', 'Walana', 'Molligoda', 'Dharga Town', 'Welipenna', 'Baduraliya',
            'Haburugala', 'Neboda', 'Palindanuwara', 'Walallawita', 'Raigama', 'Meegama', 'Tebuwana', 'Poruwadanda',
        ],
        'Kandy' => [
            'Kandy', 'Peradeniya', 'Katugastota', 'Gampola', 'Nawalapitiya', 'Kundasale', 'Digana', 'Akurana', 'Kadugannawa', 'Pilimathalawa',
            'Gelioya', 'Wattegama', 'Galagedara', 'Pallekele', 'Tennekumbura', 'Ampitiya', 'Menikhinna', 'Teldeniya', 'Madawala',
            'Ankumbura', 'Hanguranketha', 'Kengalla', 'Kulugammana', 'Pujapitiya', 'Murutalawa', 'Hataraliyadda', 'Danture', 'Gurudeniya',
            'Hasalaka', 'Wattappola', 'Kiribathkumbura', 'Mahaiyawa', 'Polgolla', 'Alawathugoda', 'Ududumbara',
            'Galaha', 'Doluwa', 'Deltota', 'Pussellawa', 'Kotmale', 'Haragama', 'Mawilmada', 'Thalathuoya', 'Kalugala', 'Medadumbara',
        ],
        'Matale' => [
            'Matale', 'Dambulla', 'Sigiriya', 'Galewela', 'Naula', 'Ukuwela', 'Rattota', 'Palapathwela', 'Yatawatta', 'Laggala',
            'Pallepola', 'Wilgamuwa', 'Elkaduwa', 'Kandalama', 'Inamaluwa', 'Kibissa', 'Melpitiya', 'Nalanda', 'Kaikawala', 'Kongahawela',
        ],
        'Nuwara Eliya' => [
            'Nuwara Eliya', 'Hatton', 'Talawakele', 'Nanu Oya', 'Ragala', 'Walapane', 'Maskeliya', 'Dickoya', 'Kotagala', 'Lindula',
            'Agarapathana', 'Bogawantalawa', 'Ginigathhena', 'Norwood', 'Pundaluoya', 'Rikillagaskada', 'Udapussellawa',
            'Kandapola', 'Maturata', 'Padiyapelella', 'Watagoda', 'Kalapitiya',
        ],
        'Galle' => [
            'Galle', 'Hikkaduwa', 'Ambalangoda', 'Karapitiya', 'Elpitiya', 'Baddegama', 'Balapitiya', 'Ahangama', 'Habaraduwa',
            'Koggala', 'Unawatuna', 'Imaduwa', 'Yakkalamulla', 'Nagoda', 'Neluwa', 'Udugama', 'Thawalama', 'Karandeniya', 'Batapola',
            'Kosgoda', 'Ahungalla', 'Induruwa', 'Pitigala', 'Wanduramba', 'Poddala', 'Boossa', 'Gonapinuwala', 'Ratgama',
            'Dodanduwa', 'Akmeemana', 'Labuduwa', 'Hapugala', 'Kalegana', 'Mapalagama', 'Thalgaswala', 'Uragasmanhandiya', 'Meetiyagoda',
        ],
        'Matara' => [
            'Matara', 'Weligama', 'Akuressa', 'Dikwella', 'Hakmana', 'Kamburupitiya', 'Deniyaya', 'Mirissa', 'Kekanadura', 'Devinuwara',
            'Dondra', 'Gandara', 'Kotapola', 'Morawaka', 'Pitabeddara', 'Mulatiyana', 'Thihagoda', 'Pasgoda', 'Malimbada', 'Athuraliya',
            'Urubokka', 'Mawarala', 'Kamburugamuwa', 'Polhena', 'Nupe', 'Walasgala',
        ],
        'Hambantota' => [
            'Hambantota', 'Tangalle', 'Tissamaharama', 'Ambalantota', 'Beliatta', 'Weeraketiya', 'Middeniya', 'Walasmulla', 'Kataragama',
            'Sooriyawewa', 'Lunugamvehera', 'Angunakolapelessa', 'Okewela', 'Kirinda', 'Ranna', 'Hungama', 'Debarawewa', 'Ridiyagama',
            'Gonnoruwa', 'Netolpitiya', 'Bandagiriya', 'Wirawila',
        ],
        'Jaffna' => [
            'Jaffna', 'Chavakachcheri', 'Point Pedro', 'Nallur', 'Kopay', 'Chunnakam', 'Tellippalai', 'Kankesanthurai', 'Manipay',
            'Karainagar', 'Kayts', 'Valvettithurai', 'Kodikamam', 'Atchuveli', 'Uduvil', 'Sandilipay', 'Chankanai', 'Velanai', 'Delft',
            'Kokuvil', 'Kondavil', 'Thirunelvely', 'Puttur', 'Maruthankerny', 'Pandatharippu',
        ],
        'Kilinochchi' => ['Kilinochchi', 'Paranthan', 'Pallai', 'Poonakary', 'Akkarayan', 'Murukandy', 'Iranamadu'],
        'Mannar' => ['Mannar', 'Talaimannar', 'Murunkan', 'Madhu', 'Pesalai', 'Adampan', 'Nanattan', 'Silavathurai', 'Erukkalampiddy'],
        'Vavuniya' => ['Vavuniya', 'Cheddikulam', 'Nedunkerny', 'Omanthai', 'Puliyankulam', 'Vavuniya South', 'Mamaduwa', 'Poovarasankulam'],
        'Mullaitivu' => ['Mullaitivu', 'Puthukudiyiruppu', 'Oddusuddan', 'Mankulam', 'Mallavi', 'Thunukkai', 'Welioya', 'Mulliyawalai'],
        'Batticaloa' => [
            'Batticaloa', 'Kattankudy', 'Eravur', 'Valaichchenai', 'Kaluwanchikudy', 'Chenkalady', 'Oddamavadi', 'Vakarai', 'Arayampathy',
            'Kokkadicholai', 'Vellavely', 'Kiran', 'Vavunathivu', 'Kalkudah', 'Pasikudah',
        ],
        'Ampara' => [
            'Ampara', 'Kalmunai', 'Akkaraipattu', 'Sainthamaruthu', 'Sammanthurai', 'Pottuvil', 'Dehiattakandiya', 'Uhana', 'Mahaoya',
            'Padiyathalawa', 'Nintavur', 'Addalaichenai', 'Thirukkovil', 'Damana', 'Inginiyagala', 'Arugam Bay', 'Karaitivu', 'Navithanveli',
            'Lahugala', 'Maruthamunai', 'Irakkamam', 'Alayadivembu',
        ],
        'Trincomalee' => [
            'Trincomalee', 'Kantale', 'Kinniya', 'Mutur', 'Nilaveli', 'China Bay', 'Kuchchaveli', 'Gomarankadawala', 'Morawewa',
            'Seruwila', 'Thampalagamuwa', 'Pulmoddai', 'Uppuveli', 'Verugal',
        ],
        'Kurunegala' => [
            'Kurunegala', 'Kuliyapitiya', 'Narammala', 'Pannala', 'Polgahawela', 'Alawwa', 'Wariyapola', 'Nikaweratiya', 'Maho',
            'Mawathagama', 'Galgamuwa', 'Ibbagamuwa', 'Hettipola', 'Giriulla', 'Bingiriya', 'Melsiripura', 'Kobeigane', 'Ridigama',
            'Pothuhera', 'Wellawa', 'Dambadeniya', 'Udubaddawa', 'Polpithigama', 'Bamunakotuwa', 'Mallawapitiya', 'Kotawehera',
            'Kanadulla', 'Panduwasnuwara', 'Ganewatta', 'Hiripitiya', 'Thoragoda', 'Rasnayakapura', 'Ehetuwewa',
            'Nagollagama', 'Abanpola', 'Mahawa', 'Gokarella', 'Bowatta',
        ],
        'Puttalam' => [
            'Puttalam', 'Chilaw', 'Wennappuwa', 'Marawila', 'Nattandiya', 'Madampe', 'Anamaduwa', 'Kalpitiya',
            'Mundel', 'Arachchikattuwa', 'Mahawewa', 'Nainamadama', 'Lunuwila', 'Bangadeniya', 'Udappuwa', 'Karuwalagaswewa', 'Norochcholai',
            'Pallama', 'Mahakumbukkadawala', 'Kirimetiyana', 'Mampuri', 'Palavi',
        ],
        'Anuradhapura' => [
            'Anuradhapura', 'Kekirawa', 'Medawachchiya', 'Tambuttegama', 'Eppawala', 'Mihintale', 'Kebithigollewa', 'Horowpothana',
            'Thalawa', 'Galenbindunuwewa', 'Nochchiyagama', 'Padaviya', 'Kahatagasdigiliya', 'Rambewa', 'Galnewa', 'Habarana',
            'Ipalogama', 'Maradankadawala', 'Rajanganaya', 'Nachchaduwa', 'Nuwaragam Palatha', 'Kalawewa', 'Palugaswewa', 'Thirappane',
            'Elayapattuwa', 'Nelliyagama',
        ],
        'Polonnaruwa' => [
            'Polonnaruwa', 'Kaduruwela', 'Hingurakgoda', 'Medirigiriya', 'Minneriya', 'Giritale', 'Aralaganwila', 'Dimbulagala',
            'Welikanda', 'Manampitiya', 'Bakamuna', 'Jayanthipura', 'Lankapura', 'Elahera', 'Sungavila',
        ],
        'Badulla' => [
            'Badulla', 'Bandarawela', 'Haputale', 'Welimada', 'Mahiyanganaya', 'Ella', 'Passara', 'Hali Ela', 'Diyatalawa', 'Lunugala',
            'Kandaketiya', 'Meegahakivula', 'Soranathota', 'Haldummulla', 'Uva Paranagama', 'Ridimaliyadda',
            'Girandurukotte', 'Demodara', 'Namunukula', 'Kappetipola', 'Ettampitiya', 'Bogahakumbura', 'Liyangahawela',
        ],
        'Monaragala' => [
            'Monaragala', 'Wellawaya', 'Bibile', 'Buttala', 'Siyambalanduwa', 'Medagama', 'Thanamalwila',
            'Badalkumbura', 'Madulla', 'Sevanagala', 'Okkampitiya', 'Kotiyagala', 'Dambagalla', 'Kumbukkana',
        ],
        'Ratnapura' => [
            'Ratnapura', 'Embilipitiya', 'Balangoda', 'Pelmadulla', 'Eheliyagoda', 'Kuruwita', 'Kahawatta', 'Rakwana', 'Kalawana',
            'Godakawela', 'Opanayaka', 'Nivithigala', 'Kolonna', 'Weligepola', 'Kahangama', 'Imbulpe', 'Ayagama', 'Elapatha',
            'Kiriella', 'Pallebedda', 'Kotiyakumbura', 'Sri Palabaddala', 'Udawalawe', 'Hidellana', 'Getahetta', 'Bulutota',
        ],
        'Kegalle' => [
            'Kegalle', 'Mawanella', 'Warakapola', 'Rambukkana', 'Ruwanwella', 'Yatiyantota', 'Deraniyagala', 'Dehiowita', 'Galigamuwa',
            'Aranayake', 'Bulathkohupitiya', 'Kitulgala', 'Hemmathagama', 'Pindeniya', 'Karawanella', 'Nelundeniya',
            'Molagoda', 'Thalgaspitiya', 'Ambepussa', 'Hettimulla', 'Dewalegama', 'Undugoda', 'Algama', 'Uthuwankanda', 'Imbulana',
        ],
    ];

    /** other spelling => listed name */
    public const ALIASES = [
        'Colombo 1' => 'Colombo 01', 'Colombo 2' => 'Colombo 02', 'Colombo 3' => 'Colombo 03', 'Colombo 4' => 'Colombo 04',
        'Colombo 5' => 'Colombo 05', 'Colombo 6' => 'Colombo 06', 'Colombo 7' => 'Colombo 07', 'Colombo 8' => 'Colombo 08',
        'Colombo 9' => 'Colombo 09', 'Col 01' => 'Colombo 01', 'Col 02' => 'Colombo 02', 'Col 03' => 'Colombo 03', 'Col 04' => 'Colombo 04',
        'Col 05' => 'Colombo 05', 'Col 06' => 'Colombo 06', 'Col 07' => 'Colombo 07', 'Col 08' => 'Colombo 08', 'Col 09' => 'Colombo 09',
        'Col 1' => 'Colombo 01', 'Col 2' => 'Colombo 02', 'Col 3' => 'Colombo 03', 'Col 4' => 'Colombo 04', 'Col 5' => 'Colombo 05',
        'Col 6' => 'Colombo 06', 'Col 7' => 'Colombo 07', 'Col 8' => 'Colombo 08', 'Col 9' => 'Colombo 09', 'Col 10' => 'Colombo 10',
        'Col 11' => 'Colombo 11', 'Col 12' => 'Colombo 12', 'Col 13' => 'Colombo 13', 'Col 14' => 'Colombo 14', 'Col 15' => 'Colombo 15',
        'Wellawatta' => 'Wellawatte', 'Kollupitiya Colombo' => 'Kollupitiya', 'Kolpetty' => 'Kollupitiya', 'Bambalapitya' => 'Bambalapitiya',
        'Dehiwela' => 'Dehiwala', 'Mt Lavinia' => 'Mount Lavinia', 'Dehiwala Mount Lavinia' => 'Dehiwala', 'Kotte' => 'Sri Jayawardenepura Kotte',
        'Ethulkotte' => 'Ethul Kotte', 'Pitakotte' => 'Pita Kotte', 'Jaela' => 'Ja Ela', 'Ja-ela' => 'Ja Ela', 'Kelaniya Town' => 'Kelaniya',
        'Mahanuwara' => 'Kandy', 'Nuwara' => 'Kandy', 'Nuwaraeliya' => 'Nuwara Eliya', 'N Eliya' => 'Nuwara Eliya',
        'Galla' => 'Galle', 'Mathara' => 'Matara', 'Mathale' => 'Matale', 'Kurunagala' => 'Kurunegala', 'Kurunegala Town' => 'Kurunegala',
        'Anuradapura' => 'Anuradhapura', 'Polonnaruwa New Town' => 'Polonnaruwa', 'Rathnapura' => 'Ratnapura', 'Kegalla' => 'Kegalle',
        'Moneragala' => 'Monaragala', 'Hambanthota' => 'Hambantota', 'Tangalla' => 'Tangalle', 'Trinco' => 'Trincomalee',
        'Kantalai' => 'Kantale', 'Mathugama' => 'Matugama', 'Dickwella' => 'Dikwella', 'Rideemaliyadda' => 'Ridimaliyadda', 'Rideegama' => 'Ridigama',
        'Keppetipola' => 'Kappetipola', 'Rathgama' => 'Ratgama',         'Hanguranketa' => 'Hanguranketha',                         'Arugambay' => 'Arugam Bay',
        'Sri Jayewardenepura Kotte' => 'Sri Jayawardenepura Kotte', 'Battaramula' => 'Battaramulla', 'Maharagma' => 'Maharagama',
        'Piliyandala Town' => 'Piliyandala', 'Kadawata' => 'Kadawatha', 'Kiribathgoda Town' => 'Kiribathgoda', 'Nugegoda Town' => 'Nugegoda',
    ];

    /** @return list<string> every listed town once, sorted, without the alias spellings */
    public static function names(): array
    {
        static $names;

        if ($names === null) {
            $all = array_merge(...array_values(self::BY_DISTRICT));
            $names = array_values(array_unique(array_filter($all, fn ($n) => ! isset(self::ALIASES[$n]))));
            sort($names, SORT_NATURAL | SORT_FLAG_CASE);
        }

        return $names;
    }

    /** @return array<string, string> town => district */
    public static function districts(): array
    {
        static $map;

        if ($map === null) {
            $map = [];
            foreach (self::BY_DISTRICT as $district => $towns) {
                foreach ($towns as $town) {
                    $map[self::ALIASES[$town] ?? $town] ??= $district;
                }
            }
        }

        return $map;
    }

    /** The listed spelling of a town, or null when it is not listed. */
    public static function canonical(?string $name): ?string
    {
        if ($name === null || trim($name) === '') {
            return null;
        }

        return self::lookup()[self::key($name)] ?? null;
    }

    /** @return array<string, string> normalised spelling => listed name (names and aliases) */
    public static function lookup(): array
    {
        static $lookup;

        if ($lookup === null) {
            $lookup = [];
            foreach (self::names() as $name) {
                $lookup[self::key($name)] = $name;
            }
            foreach (self::ALIASES as $alias => $name) {
                $lookup[self::key($alias)] ??= $name;
            }
        }

        return $lookup;
    }

    /** Lower case, letters and digits only, single spaces; "Colombo 7" and "Colombo 07" stay different keys (aliases join them). */
    public static function key(string $text): string
    {
        $text = mb_strtolower($text);
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);

        return trim(preg_replace('/\s+/', ' ', $text));
    }
}
