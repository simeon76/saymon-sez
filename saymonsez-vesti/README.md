# Saymon Sez Вести+ — WordPress приклучок

Се додава на постоечкиот сајт saymonsez.mk. Не ја менува темата, вестите ни постојната автоматизација.

## Што прави
- **Facebook:** секоја нова вест во категориите Тетово / Регион / Локално (се менува) ја објавува на Facebook страницата за ~2 мин., со линк кон saymonsez.mk и хаштагови (#Тетово #Гостивар #Полог). Макс. 8 дневно, 20 мин. размак. Работи и за вести што ги објавува автоматизацијата.
  Во уредувачот на секоја вест: кутија „Facebook“ (Автоматски / Да / Не). Во листата вести: колона 📘 и линк „Сподели на FB“.
- **Google:** мета опис, NewsArticle + Breadcrumb + Organization структурирани податоци, описи за категориите (пр. „Најнови вести од Тетово денес…“), `news-sitemap.xml` за Google News, `max-snippet` за поголеми резултати, IndexNow за Bing.

## Инсталација (2 мин.)
1. Преземи `saymonsez-vesti.zip` од ова репо.
2. WordPress → Plugins → Add New → **Upload Plugin** → избери го zip-от → Install → **Activate**.
3. Settings → **Saymon Sez Вести+**.

## Facebook токен (еднаш)
1. <https://developers.facebook.com/apps> → Create App → „Other“ → тип **Business**.
2. Tools → **Graph API Explorer** → избери ја апликацијата → *User or Page* → **Get Page Access Token** →
   дозволи `pages_show_list`, `pages_read_engagement`, `pages_manage_posts` → избери ја страницата Saymon Sez.
3. Tools → **Access Token Debugger** → залепи го токенот → **Extend Access Token** (60 дена корисничкиот токен).
4. Во Graph API Explorer со продолжениот токен повикај `me/accounts` → кај страницата копирај
   `access_token` (овој **не истекува**) и `id` (Page ID).
5. Внеси ги во поставките → штиклирај „Објавувај…“ → **Зачувај и тестирај Facebook врска**.

⚠️ Ако во Jetpack → Social е веќе поврзан Facebook, исклучи го едното за да нема двојни објави.

## Google — уште 3 чекори
1. Search Console (сајтот е веќе верификуван) → **Sitemaps** → додај `news-sitemap.xml`.
2. <https://publishercenter.google.com> → додај „Saymon Sez“ (за Google News).
3. Bing Webmaster Tools → Import from Google Search Console.
