<?php

namespace App\Support;

class PowerliftingRecords
{
    /**
     * Вагові категорії залежно від федерації: IPF перейшла на сучасну схему
     * (53-120+ чоловіки, 43-84+ жінки) ще у 2011, тому для неї — окремий набір;
     * решта федерацій досі використовують класичну схему (52-140+ / 44-90+).
     *
     * @return array<string, string[]>
     */
    public static function weightClasses(string $federation = 'default'): array
    {
        if ($federation === 'ipf') {
            return [
                'men' => ['53', '59', '66', '74', '83', '93', '105', '120', '120+'],
                'women' => ['43', '47', '52', '57', '63', '69', '76', '84', '84+'],
            ];
        }

        return [
            'men' => ['52', '56', '60', '67.5', '75', '82.5', '90', '100', '110', '125', '140', '140+'],
            'women' => ['44', '48', '52', '56', '60', '67.5', '75', '82.5', '90', '90+'],
        ];
    }

    public static function lifts(): array
    {
        return [
            'bench' => 'Жим лежачи',
            'deadlift' => 'Станова тяга',
            'total3' => 'Троєборство',
            'total2' => 'Двоборство',
        ];
    }

    public static function sexes(): array
    {
        return [
            'men' => 'Чоловіки',
            'women' => 'Жінки',
        ];
    }

    public static function federations(): array
    {
        return [
            'ipf' => 'IPF',
            'wrpf' => 'WRPF',
            'wpcgpc' => 'WPC/GPC',
            'krawa' => 'WPF-KRAWA (Україна)',
            'wpa' => 'WPA',
            'wuap' => 'WUAP',
        ];
    }

    public static function ageGroups(): array
    {
        return [
            'subjuniors' => 'Субюніори (14-18)',
            'juniors' => 'Юніори (19-23)',
            'seniors' => 'Сеніори (24-34)',
            'open' => 'Open',
            'submasters' => 'Submasters (35-39)',
            'veterans1' => 'Ветерани 1 (40+)',
            'veterans2' => 'Ветерани 2 (50+)',
            'veterans3' => 'Ветерани 3 (60+)',
            'veterans4' => 'Ветерани 4 (70+)',
        ];
    }

    /**
     * Топ-5 результатів по категорії (federation:lift:sex:ageGroup:weightClass).
     *
     * Дані згенеровані з офіційного відкритого архіву OpenPowerlifting
     * (data.openpowerlifting.org, ~4 млн виступів, розділ Raw) — по кожному
     * атлету бралось краще досягнення для цієї категорії, топ-5 відсортовано
     * за вагою. Це реальні виступи, а не вигадані числа: те, чого немає в
     * архіві для конкретної комбінації вік/вага/вправа, показується як
     * "дані уточнюються", без домислювання.
     *
     * @var array<string, array<int, array{rank: int, athlete: string, weight_kg: float, date: string}>>|null
     */
    private static ?array $data = null;

    private static function data(): array
    {
        if (self::$data === null) {
            $path = storage_path('app/private/records-top5.json');
            self::$data = file_exists($path)
                ? json_decode(file_get_contents($path), true)
                : [];
        }

        return self::$data;
    }

    private static function key(string $federation, string $lift, string $sex, string $ageGroup, string $weightClass): string
    {
        return "{$federation}:{$lift}:{$sex}:{$ageGroup}:{$weightClass}";
    }

    /**
     * @return array<int, array{rank: int, athlete: string, weight_kg: float, date: string}>
     */
    public static function topRecords(string $federation, string $lift, string $sex, string $ageGroup, string $weightClass): array
    {
        return self::data()[self::key($federation, $lift, $sex, $ageGroup, $weightClass)] ?? [];
    }

    /**
     * "Новини" — найсвіжіші чинні рекорди (rank 1) по всіх категоріях,
     * відсортовані за датою встановлення (найновіші зверху).
     *
     * @return array<int, array{federation: string, lift: string, sex: string, ageGroup: string, weightClass: string, athlete: string, weight_kg: float, date: string}>
     */
    public static function latestNews(int $limit = 15): array
    {
        $news = [];
        foreach (self::data() as $key => $entries) {
            $top = $entries[0] ?? null;
            if ($top === null || ($top['date'] ?? '') === '') {
                continue;
            }
            [$federation, $lift, $sex, $ageGroup, $weightClass] = explode(':', $key);
            $news[] = [
                'federation' => $federation,
                'lift' => $lift,
                'sex' => $sex,
                'ageGroup' => $ageGroup,
                'weightClass' => $weightClass,
                'athlete' => $top['athlete'],
                'weight_kg' => $top['weight_kg'],
                'date' => $top['date'],
            ];
        }

        usort($news, fn ($a, $b) => strcmp($b['date'], $a['date']));

        return array_slice($news, 0, $limit);
    }
}
