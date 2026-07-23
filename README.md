# Powerlifting News Bot

Окремий Telegram-бот (не пов'язаний з revenue-ботом у `plan/`). Дві кнопки:
"Новини паурліфтингу" (останні встановлені рекорди) та "Рекорди паурліфтингу"
(пошук по федерації → вправі → статі → віковій групі → ваговій категорії).

Дані — реальні виступи з офіційного відкритого архіву [OpenPowerlifting](https://www.openpowerlifting.org)
(`storage/app/private/records-top5.json`, дані у публічному домені).

Інтерфейс — двомовний: українською для користувачів з Telegram `language_code=uk`,
англійською для решти (`lang/uk/bot.php`, `lang/en/bot.php`).

## Стек

- Laravel 12 + `nutgram/laravel`, long polling (без вебхуків, без публічного домену).

## Локальний запуск

1. Отримати токен бота у @BotFather.
2. Вписати його в `.env` → `TELEGRAM_TOKEN=...`.
3. `composer install`
4. `php artisan nutgram:run`

## Деплой на Railway / Render (безкоштовний тариф)

У репозиторії є `Dockerfile` — обидві платформи підхоплюють його автоматично.

**Railway:**
1. New Project → Deploy from GitHub repo → обрати цей репозиторій.
2. У Variables додати `TELEGRAM_TOKEN` (з @BotFather) і `APP_KEY`
   (згенерувати локально: `php artisan key:generate --show`, вставити значення разом з `base64:`).
3. Railway сам збере образ з `Dockerfile` і запустить `CMD` (`php artisan nutgram:run`).
   Оскільки бот працює через long polling, а не HTTP-сервер, публічний домен/порт не потрібен.

**Render:**
1. New → Background Worker → підключити цей репозиторій.
2. Render автоматично визначить `Dockerfile`.
3. У Environment додати ті самі змінні: `TELEGRAM_TOKEN`, `APP_KEY`.
4. Start Command можна лишити порожнім — він береться з `CMD` у Dockerfile.

Після першого деплою процес працює постійно (24/7) без локального комп'ютера.
На безкоштовних тарифах можливі обмеження/засинання воркера при простої — залежить
від умов конкретної платформи.

## Логіка

- `/start` — вітання + reply-клавіатура з кнопками "Новини" / "Рекорди".
- "Новини" → топ-15 найсвіжіших чинних рекордів по всіх категоріях (`PowerliftingRecords::latestNews()`).
- "Рекорди" → інтерактивний вибір категорії, топ-5 результатів (`PowerliftingRecords::topRecords()`).

Дані про категорії, де в архіві просто немає зафіксованих виступів, показуються як
"дані уточнюються" — без вигаданих цифр.
