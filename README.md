# Saymon Sez — портал за вести (saymonsez.mk)

Автоматски портал за вести со приоритет **Тетово → Гостивар → Полог → Македонија**,
категории **Вести, Култура, Спорт, Занимливости**, автоматско објавување на
**Facebook** и SEO за **Google**. Онлајн радиото е задржано на `/radio`.

Работи на обичен cPanel хостинг (PHP 7.4+ со SQLite и cURL). Не треба MySQL.

## Што прави

| Функција | Како |
|---|---|
| Собира вести | На секои 20 мин. ги чита Google News (Тетово, Гостивар, Полог, Шкендија, култура, спорт) и македонски медиуми (RSS). |
| Приоритет | Секоја вест добива резултат: Тетово 10, Гостивар 8, Полог 6, општини во Полог 5, Македонија 1. Во насловот вреди двојно. |
| Објавува на сајтот | Наслов, кратко резиме, слика и линк „Прочитај ја целата вест на …“. Без копирање цели текстови. |
| Facebook | Ги објавува **само важните** (стандардно Тетово + Гостивар, или ⭐ „Важна“), макс. 8 дневно, со размак од 25 мин., со хаштагови #Тетово #Гостивар. |
| Твои вести | Админ панел `/admin.php`: пишуваш свои вести со слика; можеш веднаш да ги пратиш на Facebook. |
| SEO | Убави URL-а (`/vest/123-pozhar-vo-tetovo`), `sitemap.xml`, Google News sitemap, RSS, schema.org `NewsArticle`, Open Graph, страници „Вести Тетово“, „Вести Гостивар“, IndexNow за Bing. |

## Поставување (еднаш, ~20 минути)

### 1. Качи ги датотеките
cPanel → **File Manager** → `public_html`
1. Избриши ги старите `index.html`, `admin.html`, `login.html`, `*.js` од радиото (ако се таму).
2. Качи ја **содржината** на папката `public_html/` од ова репо (вклучително `.htaccess` —
   во File Manager → Settings → вклучи „Show Hidden Files“).
3. Папките `data/` и `uploads/` мора да може да се пишува во нив (дозволи 755).

### 2. Провери PHP верзија
cPanel → **Select PHP Version** / MultiPHP Manager → PHP 8.1 или понова, со вклучени
`pdo_sqlite`, `curl`, `mbstring`, `fileinfo`.

### 3. Админ лозинка
Отвори `https://saymonsez.mk/admin.php` → постави лозинка (мин. 10 знаци). Потоа кликни
**🔄 Собери вести сега** — за неколку секунди ќе се појават првите вести.

### 4. Cron (автоматика)
cPanel → **Cron Jobs** → Common Settings: „Every 15/20 minutes“, команда:
```
/usr/local/bin/php /home/saymonsezmk/public_html/cron/fetch.php >/dev/null 2>&1
```
(Точната команда е прикажана и во админ → Поставки.)

### 5. Facebook автоматско објавување
1. Оди на <https://developers.facebook.com/apps> → **Create App** → тип „Business“.
2. Додај производ **Facebook Login for Business** (или користи Graph API Explorer).
3. Во **Graph API Explorer**: избери ја апликацијата → „Get Page Access Token“ →
   дозволи `pages_manage_posts`, `pages_read_engagement`, `pages_show_list` → избери ја страницата Saymon Sez.
4. Претвори го во **трајен токен**: Access Token Debugger → „Extend Access Token“, па
   со долготрајниот кориснички токен повикај `GET /me/accounts` — `access_token` за
   страницата **не истекува**.
5. Page ID: на Facebook страницата → About → Page transparency (или од `/me/accounts`).
6. Админ → **Поставки** → внеси Page ID и токен → штиклирај „Автоматски објавувај“ →
   **Тестирај Facebook врска**.

### 6. Google (за да се појавува почесто)
1. <https://search.google.com/search-console> → Add property → `saymonsez.mk` (URL prefix:
   `https://saymonsez.mk/`) → метод „HTML tag“ → копирај го само кодот од `content="…"` во
   админ → Поставки → Google верификација → Verify.
2. Search Console → **Sitemaps** → додај `sitemap.xml` и `news-sitemap.xml`.
3. Истото во **Bing Webmaster Tools** (може да увезе од Google со еден клик).
4. **Google Business Profile** за Saymon Sez со адреса во Тетово и линк кон сајтот.
5. На Facebook страницата во „About“ стави го линкот `https://saymonsez.mk`.

## Совети за Google
- Google најмногу ги рангира **оригиналните** текстови. Автоматските вести носат свежина
  и посети, но 2–3 **свои** вести неделно за Тетово (со своја фотографија) прават најголема разлика.
  Можеш и да уредиш автоматска вест и да додадеш свој текст во „Содржина“.
- Секоја своја вест означи ја ⭐ „Важна“ → оди на Facebook → луѓето кликаат → Google гледа посети.
- Наслов со името на градот („Тетово: …“) помага при пребарување „вести Тетово“.

## Прилагодување
- Извори и ограничувања: копирај `config.sample.php` → `config.php` (формат во `inc/defaults.php`).
- Клучни зборови и приоритети: `inc/classify.php`.
- Дневник на собирањето: админ → **Дневник**.

## Локален тест
```
cd public_html && php -S 127.0.0.1:8000 index.php
```
