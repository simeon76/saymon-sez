<?php
declare(strict_types=1);

/*
 * Приоритет: Тетово (10) > Гостивар (8) > Полог (6) > општини во Полог (5) > Македонија.
 * Совпаѓање во насловот вреди двојно.
 */
const CITY_RULES = [
    'tetovo' => [10, [
        '/\bтетов(о|ско|ски|ска|ските|скиот|ската|ец|чани|чанец|чанка|чанецот)?\b/u',
        '/\btetov(o|a|ë|es|ës)\b/u',
        '/\b(шкендија|shkendija|тетекс|teteks|шарена џамија|арабати баба)\b/u',
    ]],
    'gostivar' => [8, [
        '/\bгостивар(ец|ци|чани|ско|ски|ска|скиот|ската|ските)?\b/u',
        '/\bgostivar(i|it|ë)?\b/u',
    ]],
    'polog' => [6, [
        '/\bполо(г|гот|шки|шкиот|шка|шкиот|шкиот регион|шкиот крај)\b/u',
        '/\bpollog(u|ut)?\b/u',
        // општини и места во Полог — 5
        '/\b(јегуновце|теарце|желино|боговиње|брвеница|врапчиште|маврово|ростуше|попова шапка|шар планина|вруток|лешок|вратница|ќафа|дебреше|zhelin[oë]|tearc[ëe]|bogovin[ëe]|vrapçisht[ëe]|brvenic[aë]|jegunovc[ëe])\b/u',
    ]],
];

const CATEGORY_RULES = [
    'sport' => '/\b(фудбал\w*|ракомет\w*|кошарка\w*|одбојка\w*|натпревар\w*|голот|голови|голман\w*|лига\w*|шампион\w*|спорт\w*|тренер\w*|репрезентац\w*|шкендија|тетекс|работнички|вардар|струга|победа|пораз|реми|атлети\w*|тенис\w*|турнир\w*|медал\w*|ффм|уефа|фифа|скијач\w*|маратон\w*|futboll\w*)\b/u',
    'kultura' => '/\b(култур\w*|концерт\w*|изложб\w*|театар\w*|театарск\w*|фестивал\w*|книг\w*|роман\w*|поет\w*|поезија|музеј\w*|кино|филм\w*|уметн\w*|музик\w*|пеач\w*|пејач\w*|традиц\w*|фолклор\w*|манастир\w*|наследств\w*|премиер[аи]|галериј\w*|литератур\w*|писател\w*|ансамбл\w*)\b/u',
    'zanimlivosti' => '/\b(интересн\w*|необичн\w*|рекорд\w*|чудн\w*|неверојатн\w*|вирал\w*|занимлив\w*|љубопит\w*|туриз\w*|туристи\w*|природ\w*|најстар\w*|најголем\w*|прв пат|животни\w*|рецепт\w*|природна убавина)\b/u',
];

/**
 * @return array{score:int, city:string, category:string}
 */
function classify(string $title, string $text, array $feed = []): array
{
    $t = lower($title);
    $x = lower($text);
    $best = 'makedonija';
    $bestScore = 0;
    $total = (int)($feed['base_score'] ?? 0);

    foreach (CITY_RULES as $city => [$weight, $patterns]) {
        $cityScore = 0;
        foreach ($patterns as $i => $re) {
            $w = ($city === 'polog' && $i === 2) ? 5 : $weight;
            if (preg_match($re, $t)) {
                $cityScore = max($cityScore, $w * 2);
            } elseif (preg_match($re, $x)) {
                $cityScore = max($cityScore, $w);
            }
        }
        if ($cityScore > $bestScore) {
            $bestScore = $cityScore;
            $best = $city;
        }
    }
    if ($bestScore === 0 && isset($feed['city'], CITY_RULES[$feed['city']])) {
        $best = $feed['city'];
        $bestScore = CITY_RULES[$best][0];
    }
    $total += $bestScore;

    $category = $feed['category'] ?? null;
    if (!$category) {
        $category = 'vesti';
        $bestHits = 0;
        foreach (CATEGORY_RULES as $cat => $re) {
            $hits = preg_match_all($re, $t) * 2 + preg_match_all($re, $x);
            if ($hits > $bestHits) {
                $bestHits = $hits;
                $category = $cat;
            }
        }
        if ($bestHits < 2) {
            $category = 'vesti'; // еден случаен збор во текстот не е доволен
        }
    }

    return ['score' => $total, 'city' => $best, 'category' => $category];
}
