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
*/

const NEWS_BUTTON = 'Новини паурліфтингу';
const RECORDS_BUTTON = 'Рекорди паурліфтингу';

$mainKeyboard = ReplyKeyboardMarkup::make(resize_keyboard: true)
    ->addRow(KeyboardButton::make(NEWS_BUTTON), KeyboardButton::make(RECORDS_BUTTON));

$bot->onCommand('start', function (Nutgram $bot) use ($mainKeyboard) {
    $bot->sendMessage(
        text: "Привіт! Обери, що цікавить:\n📰 Новини — останні встановлені рекорди\n🏆 Рекорди — пошук по федераціях/категоріях",
        reply_markup: $mainKeyboard,
    );
})->description('Почати роботу з ботом');

function plFederationKeyboard(): InlineKeyboardMarkup
{
    $keyboard = InlineKeyboardMarkup::make();
    foreach (PowerliftingRecords::federations() as $key => $label) {
        $keyboard->addRow(InlineKeyboardButton::make($label, callback_data: "pl:fed:{$key}"));
    }

    return $keyboard;
}

// Кнопка "Новини паурліфтингу" -> список найсвіжіших чинних рекордів по всіх категоріях.
$bot->onText(NEWS_BUTTON, function (Nutgram $bot) {
    $news = PowerliftingRecords::latestNews(15);

    if ($news === []) {
        $bot->sendMessage(text: 'Новин поки немає.');

        return;
    }

    $lines = ['📰 <b>Останні рекорди паурліфтингу:</b>', ''];
    foreach ($news as $item) {
        $lines[] = sprintf(
            '• %s: <b>%s кг</b> — %s (%s, %s, %s, до %s кг) — %s',
            PowerliftingRecords::lifts()[$item['lift']],
            $item['weight_kg'],
            $item['athlete'],
            PowerliftingRecords::federations()[$item['federation']],
            PowerliftingRecords::sexes()[$item['sex']],
            PowerliftingRecords::ageGroups()[$item['ageGroup']],
            $item['weightClass'],
            $item['date'],
        );
    }
    $bot->sendMessage(text: implode("\n", $lines), parse_mode: 'HTML');
});

// Кнопка "Рекорди паурліфтингу" -> вибір федерації.
$bot->onText(RECORDS_BUTTON, function (Nutgram $bot) {
    $bot->sendMessage(
        text: '🏋️ Обери федерацію:',
        reply_markup: plFederationKeyboard(),
    );
});

// Крок 2: федерація обрана -> вибір вправи
$bot->onCallbackQueryData('pl:fed:{fed}', function (Nutgram $bot, string $fed) {
    $keyboard = InlineKeyboardMarkup::make();
    foreach (PowerliftingRecords::lifts() as $key => $label) {
        $keyboard->addRow(InlineKeyboardButton::make($label, callback_data: "pl:lift:{$fed}:{$key}"));
    }
    $keyboard->addRow(InlineKeyboardButton::make('« Назад', callback_data: 'pl:back:fed'));

    $bot->answerCallbackQuery();
    $bot->editMessageText(
        text: '🏋️ '.PowerliftingRecords::federations()[$fed]."\n\nОбери вправу:",
        reply_markup: $keyboard,
    );
});

// Крок 3: вправа обрана -> вибір статі
$bot->onCallbackQueryData('pl:lift:{fed}:{lift}', function (Nutgram $bot, string $fed, string $lift) {
    $keyboard = InlineKeyboardMarkup::make();
    foreach (PowerliftingRecords::sexes() as $key => $label) {
        $keyboard->addRow(InlineKeyboardButton::make($label, callback_data: "pl:sex:{$fed}:{$lift}:{$key}"));
    }
    $keyboard->addRow(InlineKeyboardButton::make('« Назад', callback_data: "pl:fed:{$fed}"));

    $bot->answerCallbackQuery();
    $bot->editMessageText(
        text: '🏋️ '.PowerliftingRecords::federations()[$fed].' — '.PowerliftingRecords::lifts()[$lift]."\n\nОбери стать:",
        reply_markup: $keyboard,
    );
});

// Крок 4: стать обрана -> вибір вікової групи
$bot->onCallbackQueryData('pl:sex:{fed}:{lift}:{sex}', function (Nutgram $bot, string $fed, string $lift, string $sex) {
    $keyboard = InlineKeyboardMarkup::make();
    $row = [];
    foreach (PowerliftingRecords::ageGroups() as $key => $label) {
        $row[] = InlineKeyboardButton::make($label, callback_data: "pl:age:{$fed}:{$lift}:{$sex}:{$key}");
        if (count($row) === 2) {
            $keyboard->addRow(...$row);
            $row = [];
        }
    }
    if ($row !== []) {
        $keyboard->addRow(...$row);
    }
    $keyboard->addRow(InlineKeyboardButton::make('« Назад', callback_data: "pl:lift:{$fed}:{$lift}"));

    $bot->answerCallbackQuery();
    $bot->editMessageText(
        text: '🏋️ '.PowerliftingRecords::federations()[$fed].' — '.PowerliftingRecords::lifts()[$lift]
            .' — '.PowerliftingRecords::sexes()[$sex]."\n\nОбери вікову групу:",
        reply_markup: $keyboard,
    );
});

// Крок 5: вікова група обрана -> вибір вагової категорії
$bot->onCallbackQueryData('pl:age:{fed}:{lift}:{sex}:{age}', function (Nutgram $bot, string $fed, string $lift, string $sex, string $age) {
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
    $keyboard->addRow(InlineKeyboardButton::make('« Назад', callback_data: "pl:sex:{$fed}:{$lift}:{$sex}"));

    $bot->answerCallbackQuery();
    $bot->editMessageText(
        text: '🏋️ '.PowerliftingRecords::federations()[$fed].' — '.PowerliftingRecords::lifts()[$lift]
            .' — '.PowerliftingRecords::sexes()[$sex].' — '.PowerliftingRecords::ageGroups()[$age]
            ."\n\nОбери вагову категорію (кг):",
        reply_markup: $keyboard,
    );
});

// Крок 6: вагова категорія обрана -> показ топ-5 результатів у категорії
$bot->onCallbackQueryData('pl:wc:{fed}:{lift}:{sex}:{age}:{wc}', function (Nutgram $bot, string $fed, string $lift, string $sex, string $age, string $wc) {
    $top5 = PowerliftingRecords::topRecords($fed, $lift, $sex, $age, $wc);

    $keyboard = InlineKeyboardMarkup::make()
        ->addRow(InlineKeyboardButton::make('« Назад', callback_data: "pl:age:{$fed}:{$lift}:{$sex}:{$age}"));

    $header = sprintf(
        "🏋️ <b>%s</b>\n%s, %s, %s, до %s кг\n",
        PowerliftingRecords::federations()[$fed],
        PowerliftingRecords::lifts()[$lift],
        PowerliftingRecords::sexes()[$sex],
        PowerliftingRecords::ageGroups()[$age],
        $wc,
    );

    if ($top5 === []) {
        $body = "\nДані уточнюються — в архіві немає підтверджених виступів для цієї категорії.";
    } else {
        $medals = ['🥇', '🥈', '🥉', '4.', '5.'];
        $lines = ["\n<b>Топ-5:</b>"];
        foreach ($top5 as $i => $entry) {
            $medal = $medals[$i] ?? ($entry['rank'].'.');
            $lines[] = "{$medal} {$entry['weight_kg']} кг — {$entry['athlete']} ({$entry['date']})";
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
    $bot->answerCallbackQuery();
    $bot->editMessageText(
        text: '🏋️ Обери федерацію:',
        reply_markup: plFederationKeyboard(),
    );
});
