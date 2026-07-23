<?php
/** @var SergiX44\Nutgram\Nutgram $bot */

use App\Support\PowerliftingRecords;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;
use SergiX44\Nutgram\Telegram\Types\Keyboard\KeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\ReplyKeyboardMarkup;

/*
|--------------------------------------------------------------------------
| Nutgram Handlers
|--------------------------------------------------------------------------
|
| Ієрархія вибору: федерація -> вправа -> стать -> вікова група -> вагова
| категорія -> показ рекорду. Дані — лише перевірені (PowerliftingRecords),
| для решти комбінацій показується "дані уточнюються".
|
| Мова інтерфейсу визначається по Telegram language_code користувача:
| "uk" -> українська, усе інше -> англійська (підтримуються лише ці дві
| локалі — lang/uk/bot.php, lang/en/bot.php).
|
*/

const SUPPORTED_LOCALES = ['uk', 'en'];

function plLocale(Nutgram $bot): string
{
    $code = $bot->user()?->language_code ?? 'en';
    $code = strtolower(substr($code, 0, 2));

    return in_array($code, SUPPORTED_LOCALES, true) ? $code : 'en';
}

function plMainKeyboard(string $locale): ReplyKeyboardMarkup
{
    return ReplyKeyboardMarkup::make(resize_keyboard: true)->addRow(
        KeyboardButton::make(__('bot.button_news', [], $locale)),
        KeyboardButton::make(__('bot.button_records', [], $locale)),
    );
}

function plFederationKeyboard(string $locale): InlineKeyboardMarkup
{
    $keyboard = InlineKeyboardMarkup::make();
    foreach (PowerliftingRecords::federations($locale) as $key => $label) {
        $keyboard->addRow(InlineKeyboardButton::make($label, callback_data: "pl:fed:{$key}"));
    }

    return $keyboard;
}

$bot->onCommand('start', function (Nutgram $bot) {
    $locale = plLocale($bot);
    $bot->sendMessage(
        text: __('bot.start_greeting', [], $locale),
        reply_markup: plMainKeyboard($locale),
    );
})->description('Почати роботу з ботом / Start the bot');

// Кнопка "Новини" (укр/англ) -> список найсвіжіших чинних рекордів по всіх категоріях.
$newsPattern = preg_quote(__('bot.button_news', [], 'uk'), '/').'|'.preg_quote(__('bot.button_news', [], 'en'), '/');
$bot->onText($newsPattern, function (Nutgram $bot) {
    $locale = plLocale($bot);
    $news = PowerliftingRecords::latestNews(15);

    if ($news === []) {
        $bot->sendMessage(text: __('bot.no_news', [], $locale));

        return;
    }

    $lines = [__('bot.news_title', [], $locale), ''];
    foreach ($news as $item) {
        $lines[] = sprintf(
            '• %s: <b>%s %s</b> — %s (%s, %s, %s, %s) — %s',
            PowerliftingRecords::lifts($locale)[$item['lift']],
            $item['weight_kg'],
            __('bot.kg', [], $locale),
            $item['athlete'],
            PowerliftingRecords::federations($locale)[$item['federation']],
            PowerliftingRecords::sexes($locale)[$item['sex']],
            PowerliftingRecords::ageGroups($locale)[$item['ageGroup']],
            __('bot.up_to_kg', ['wc' => $item['weightClass']], $locale),
            $item['date'],
        );
    }
    $bot->sendMessage(text: implode("\n", $lines), parse_mode: 'HTML');
});

// Кнопка "Рекорди" (укр/англ) -> вибір федерації.
$recordsPattern = preg_quote(__('bot.button_records', [], 'uk'), '/').'|'.preg_quote(__('bot.button_records', [], 'en'), '/');
$bot->onText($recordsPattern, function (Nutgram $bot) {
    $locale = plLocale($bot);
    $bot->sendMessage(
        text: __('bot.choose_federation', [], $locale),
        reply_markup: plFederationKeyboard($locale),
    );
});

// Крок 2: федерація обрана -> вибір вправи
$bot->onCallbackQueryData('pl:fed:{fed}', function (Nutgram $bot, string $fed) {
    $locale = plLocale($bot);
    $keyboard = InlineKeyboardMarkup::make();
    foreach (PowerliftingRecords::lifts($locale) as $key => $label) {
        $keyboard->addRow(InlineKeyboardButton::make($label, callback_data: "pl:lift:{$fed}:{$key}"));
    }
    $keyboard->addRow(InlineKeyboardButton::make(__('bot.back', [], $locale), callback_data: 'pl:back:fed'));

    $bot->answerCallbackQuery();
    $bot->editMessageText(
        text: '🏋️ '.PowerliftingRecords::federations($locale)[$fed]."\n\n".__('bot.choose_lift', [], $locale),
        reply_markup: $keyboard,
    );
});

// Крок 3: вправа обрана -> вибір статі
$bot->onCallbackQueryData('pl:lift:{fed}:{lift}', function (Nutgram $bot, string $fed, string $lift) {
    $locale = plLocale($bot);
    $keyboard = InlineKeyboardMarkup::make();
    foreach (PowerliftingRecords::sexes($locale) as $key => $label) {
        $keyboard->addRow(InlineKeyboardButton::make($label, callback_data: "pl:sex:{$fed}:{$lift}:{$key}"));
    }
    $keyboard->addRow(InlineKeyboardButton::make(__('bot.back', [], $locale), callback_data: "pl:fed:{$fed}"));

    $bot->answerCallbackQuery();
    $bot->editMessageText(
        text: '🏋️ '.PowerliftingRecords::federations($locale)[$fed].' — '.PowerliftingRecords::lifts($locale)[$lift]
            ."\n\n".__('bot.choose_sex', [], $locale),
        reply_markup: $keyboard,
    );
});

// Крок 4: стать обрана -> вибір вікової групи
$bot->onCallbackQueryData('pl:sex:{fed}:{lift}:{sex}', function (Nutgram $bot, string $fed, string $lift, string $sex) {
    $locale = plLocale($bot);
    $keyboard = InlineKeyboardMarkup::make();
    $row = [];
    foreach (PowerliftingRecords::ageGroups($locale) as $key => $label) {
        $row[] = InlineKeyboardButton::make($label, callback_data: "pl:age:{$fed}:{$lift}:{$sex}:{$key}");
        if (count($row) === 2) {
            $keyboard->addRow(...$row);
            $row = [];
        }
    }
    if ($row !== []) {
        $keyboard->addRow(...$row);
    }
    $keyboard->addRow(InlineKeyboardButton::make(__('bot.back', [], $locale), callback_data: "pl:lift:{$fed}:{$lift}"));

    $bot->answerCallbackQuery();
    $bot->editMessageText(
        text: '🏋️ '.PowerliftingRecords::federations($locale)[$fed].' — '.PowerliftingRecords::lifts($locale)[$lift]
            .' — '.PowerliftingRecords::sexes($locale)[$sex]."\n\n".__('bot.choose_age', [], $locale),
        reply_markup: $keyboard,
    );
});

// Крок 5: вікова група обрана -> вибір вагової категорії
$bot->onCallbackQueryData('pl:age:{fed}:{lift}:{sex}:{age}', function (Nutgram $bot, string $fed, string $lift, string $sex, string $age) {
    $locale = plLocale($bot);
    $keyboard = InlineKeyboardMarkup::make();
    $row = [];
    foreach (PowerliftingRecords::weightClasses($fed)[$sex] as $weightClass) {
        $row[] = InlineKeyboardButton::make($weightClass, callback_data: "pl:wc:{$fed}:{$lift}:{$sex}:{$age}:{$weightClass}");
        if (count($row) === 3) {
            $keyboard->addRow(...$row);
            $row = [];
        }
    }
    if ($row !== []) {
        $keyboard->addRow(...$row);
    }
    $keyboard->addRow(InlineKeyboardButton::make(__('bot.back', [], $locale), callback_data: "pl:sex:{$fed}:{$lift}:{$sex}"));

    $bot->answerCallbackQuery();
    $bot->editMessageText(
        text: '🏋️ '.PowerliftingRecords::federations($locale)[$fed].' — '.PowerliftingRecords::lifts($locale)[$lift]
            .' — '.PowerliftingRecords::sexes($locale)[$sex].' — '.PowerliftingRecords::ageGroups($locale)[$age]
            ."\n\n".__('bot.choose_weight', [], $locale),
        reply_markup: $keyboard,
    );
});

// Крок 6: вагова категорія обрана -> показ топ-5 результатів у категорії
$bot->onCallbackQueryData('pl:wc:{fed}:{lift}:{sex}:{age}:{wc}', function (Nutgram $bot, string $fed, string $lift, string $sex, string $age, string $wc) {
    $locale = plLocale($bot);
    $top5 = PowerliftingRecords::topRecords($fed, $lift, $sex, $age, $wc);

    $keyboard = InlineKeyboardMarkup::make()
        ->addRow(InlineKeyboardButton::make(__('bot.back', [], $locale), callback_data: "pl:age:{$fed}:{$lift}:{$sex}:{$age}"));

    $header = sprintf(
        "🏋️ <b>%s</b>\n%s, %s, %s, %s\n",
        PowerliftingRecords::federations($locale)[$fed],
        PowerliftingRecords::lifts($locale)[$lift],
        PowerliftingRecords::sexes($locale)[$sex],
        PowerliftingRecords::ageGroups($locale)[$age],
        __('bot.up_to_kg', ['wc' => $wc], $locale),
    );

    if ($top5 === []) {
        $body = "\n".__('bot.data_pending', [], $locale);
    } else {
        $medals = ['🥇', '🥈', '🥉', '4.', '5.'];
        $lines = ["\n<b>".__('bot.top5_title', [], $locale).'</b>'];
        foreach ($top5 as $i => $entry) {
            $medal = $medals[$i] ?? ($entry['rank'].'.');
            $lines[] = "{$medal} {$entry['weight_kg']} ".__('bot.kg', [], $locale)." — {$entry['athlete']} ({$entry['date']})";
        }
        $body = implode("\n", $lines);
    }

    $bot->answerCallbackQuery();
    $bot->editMessageText(
        text: $header.$body,
        parse_mode: 'HTML',
        reply_markup: $keyboard,
    );
});

// Кнопка "Назад" з екрана вибору федерації -> повернення до початкового списку федерацій
$bot->onCallbackQueryData('pl:back:fed', function (Nutgram $bot) {
    $locale = plLocale($bot);
    $bot->answerCallbackQuery();
    $bot->editMessageText(
        text: __('bot.choose_federation', [], $locale),
        reply_markup: plFederationKeyboard($locale),
    );
});
