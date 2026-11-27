<?php
/**
 * Стандардни поставки. НЕ ги менувај тука — копирај config.sample.php во
 * config.php и смени го само она што ти треба. Дел од поставките
 * (Facebook, Google, автоматско објавување) се менуваат и од админ панелот.
 */
return [
    'site_name'        => 'Saymon Sez',
    'site_url'         => 'https://saymonsez.mk',
    'site_tagline'     => 'Вести од Тетово, Гостивар и Полог',
    'site_description' => 'Saymon Sez — најнови вести од Тетово, Гостивар и Полошкиот регион, '
                        . 'како и најважното од Македонија: култура, спорт и занимливости.',
    'timezone'         => 'Europe/Skopje',
    'data_dir'         => __DIR__ . '/../data',
    'uploads_dir'      => __DIR__ . '/../uploads',

    // --- Автоматско собирање вести -----------------------------------------
    'auto_publish'      => true,  // false = вестите чекаат одобрување во админ
    'max_age_hours'     => 36,    // постари вести од фидот се игнорираат
    'max_new_per_run'   => 20,    // максимум нови вести по едно извршување
    'enrich_from_page'  => true,  // земи слика и опис од оригиналната страница
    'keep_days'         => 0,     // 0 = никогаш не бриши стари автоматски вести

    /*
     * Извори (RSS/Atom). Полиња:
     *   url, name
     *   limit      — колку најдобри вести од овој извор по извршување
     *   min_score  — минимален резултат за да се објави (види inc/classify.php)
     *   base_score — додаден резултат (национални извори = 1)
     *   category   — (опционално) присилна категорија
     *   city       — (опционално) град ако не се спомнува во насловот/текстот
     *                (Google го нашол зборот во целиот текст на веста)
     *   google     — true за Google News фидови
     */
    'feeds' => [
        // Локални — највисок приоритет (Тетово > Гостивар > Полог)
        ['url' => 'https://news.google.com/rss/search?q=%D0%A2%D0%B5%D1%82%D0%BE%D0%B2%D0%BE+when:2d&hl=mk&gl=MK&ceid=MK:mk',
         'name' => 'Google News: Тетово', 'limit' => 10, 'min_score' => 10, 'city' => 'tetovo', 'google' => true],
        ['url' => 'https://news.google.com/rss/search?q=%D0%93%D0%BE%D1%81%D1%82%D0%B8%D0%B2%D0%B0%D1%80+when:2d&hl=mk&gl=MK&ceid=MK:mk',
         'name' => 'Google News: Гостивар', 'limit' => 7, 'min_score' => 8, 'city' => 'gostivar', 'google' => true],
        ['url' => 'https://news.google.com/rss/search?q=%D0%9F%D0%BE%D0%BB%D0%BE%D0%B3+OR+%D0%9F%D0%BE%D0%BB%D0%BE%D1%88%D0%BA%D0%B8+when:2d&hl=mk&gl=MK&ceid=MK:mk',
         'name' => 'Google News: Полог', 'limit' => 5, 'min_score' => 5, 'city' => 'polog', 'google' => true],
        ['url' => 'https://news.google.com/rss/search?q=%D0%A8%D0%BA%D0%B5%D0%BD%D0%B4%D0%B8%D1%98%D0%B0+when:2d&hl=mk&gl=MK&ceid=MK:mk',
         'name' => 'Google News: Шкендија', 'limit' => 3, 'min_score' => 5, 'city' => 'tetovo', 'google' => true, 'category' => 'sport'],

        // Македонија — култура, спорт, занимливости (помалку, само најдоброто)
        ['url' => 'https://news.google.com/rss/search?q=%D0%9C%D0%B0%D0%BA%D0%B5%D0%B4%D0%BE%D0%BD%D0%B8%D1%98%D0%B0+%D0%BA%D1%83%D0%BB%D1%82%D1%83%D1%80%D0%B0+when:1d&hl=mk&gl=MK&ceid=MK:mk',
         'name' => 'Google News: Култура', 'limit' => 2, 'min_score' => 0, 'base_score' => 1, 'google' => true, 'category' => 'kultura'],
        ['url' => 'https://news.google.com/rss/search?q=%D0%9C%D0%B0%D0%BA%D0%B5%D0%B4%D0%BE%D0%BD%D0%B8%D1%98%D0%B0+%D1%81%D0%BF%D0%BE%D1%80%D1%82+when:1d&hl=mk&gl=MK&ceid=MK:mk',
         'name' => 'Google News: Спорт', 'limit' => 2, 'min_score' => 0, 'base_score' => 1, 'google' => true, 'category' => 'sport'],
        ['url' => 'https://slobodenpecat.mk/feed/',          'name' => 'Слободен печат', 'limit' => 3, 'min_score' => 0, 'base_score' => 1],
        ['url' => 'https://novamakedonija.com.mk/feed/',     'name' => 'Нова Македонија', 'limit' => 3, 'min_score' => 0, 'base_score' => 1],
        ['url' => 'https://lokalno.mk/feed/',                'name' => 'Локално',         'limit' => 3, 'min_score' => 0, 'base_score' => 1],
    ],

    // --- Facebook (се поставува од админ панелот) ---------------------------
    'fb_enabled'       => false,
    'fb_page_id'       => '',
    'fb_page_token'    => '',
    'fb_graph_version' => 'v21.0',
    'fb_min_score'     => 8,   // 10+ = Тетово, 8+ = Гостивар, 5+ = Полог
    'fb_max_per_day'   => 8,
    'fb_max_per_run'   => 2,
    'fb_min_gap_min'   => 25,  // минимум минути помеѓу две објави
    'fb_max_age_hours' => 12,  // не објавувај стари вести на Facebook

    // --- SEO ---------------------------------------------------------------
    'google_site_verification' => '',
    'bing_site_verification'   => '',
    'indexnow_enabled'         => true,

    // --- Радио --------------------------------------------------------------
    'radio_playlist' => [],   // YouTube ID-а, пр. ['dQw4w9WgXcQ', '...']
    'radio_jingle'   => '',
];
