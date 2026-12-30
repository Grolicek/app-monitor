<?php

declare(strict_types=1);

use App\Modules\Issues\IssueWriter;
use App\Modules\Issues\Text\OutsideText;
use App\Modules\Issues\Text\PersonalData;
use Tests\Feature\Issues\IssueFixtures;

/** Everything that Markdown would still interpret, which is the text outside code blocks and code spans. */
function interpretedMarkdown(string $body): string
{
    $withoutBlocks = preg_replace('/^(`{3,})text\n.*?\n\1$/ms', '', $body);

    return preg_replace('/`[^`\n]+`/', '', $withoutBlocks);
}

it('writes error, trace, release, times, count and link', function () {
    $problem = IssueFixtures::problem(IssueFixtures::environment(), [
        'first_seen_at' => '2026-05-01 10:00:00',
        'last_seen_at' => '2026-05-01 12:30:00',
        'context' => [
            'message' => 'The cart is empty',
            'trace' => [['file' => 'app/Cart.php:12', 'source' => 'Cart->pay()', 'code' => ['12' => '$secretLine'], 'isApplication' => true]],
        ],
    ]);

    expect(app(IssueWriter::class)->body($problem))
        ->toContain('The cart is empty', '#0 app/Cart.php:12 Cart->pay()', 'Release `1.4.0`', 'Seen 3 times')
        ->toContain('First seen 2026-05-01 10:00 UTC', 'Last seen 2026-05-01 12:30 UTC', "/problems/{$problem->id})")
        ->not->toContain('$secretLine');
});

it('keeps hostile text inside code', function (string $payload) {
    $environment = IssueFixtures::environment(project: ['name' => $payload]);
    $environment->update(['name' => $payload]);
    $problem = IssueFixtures::problem($environment, [
        'title' => $payload,
        'release' => $payload,
        'context' => [
            'message' => $payload,
            'exceptionClass' => $payload,
            'file' => $payload,
            'line' => $payload,
            'trace' => [['file' => $payload, 'source' => $payload], 'text', ['file' => ['nested']]],
        ],
    ]);
    $writer = app(IssueWriter::class);

    foreach ([$writer->body($problem), $writer->reopenedComment($problem)] as $body) {
        expect(interpretedMarkdown($body))->not->toContain('@admin', 'evil', '/close', '<img', '#12');
    }

    expect($writer->title($problem))->not->toContain('@admin', '#12', '`', '<', "\n");
})->with([
    'mention' => '@admin evil #12',
    'closing fence' => "```\n/close\n@admin <img src=evil>\n```",
    'long fence' => "``````````\n@admin evil\n``````````",
    'fence with carriage return' => "a\r```\r@admin evil\r",
    'fence with line separator' => "a\u{2028}```\u{2028}@admin evil",
    'code span' => '`@admin` ` evil `` @admin #12',
    'hidden characters' => "@\u{200B}admin @admin \u{202E}evil",
    'fence hidden by a control character' => "`\x02``\n@admin evil\n``\x01`\n@admin",
]);

it('repairs broken encoding and removes null bytes', function () {
    expect(OutsideText::block("`\x00``\n@admin \xC3\x28", 100))->toBe("````text\n```\n@admin ?(\n````");
});

it('removes personal data and secrets', function (string $text, string $forbidden) {
    expect(PersonalData::remove($text))->not->toContain($forbidden);
})->with([
    ['Mail to jane.doe@example.com failed', 'jane'],
    ['SQLSTATE[23505] (Connection: pgsql, SQL: insert into users (name) values (Jane Doe))', 'Jane'],
    ['DETAIL: Key (email)=(Jane Doe) already exists.', 'Jane'],
    ["Duplicate entry 'Jane Doe' for key 'users_name'", 'Jane'],
    ['GET https://user:pass@example.com/orders?name=Jane', 'Jane'],
    ['GET https://user:pass@example.com/orders?name=Jane', 'pass'],
    ['Authorization: Bearer abcdefgh12345678', 'abcdefgh'],
    ['password=hunter2 rejected', 'hunter2'],
    ['{"api_key":"hunter2"}', 'hunter2'],
    ['No route to 10.20.30.40', '10.20'],
    ['No route to 2001:db8::1', 'db8'],
    ['Call +421 905 123 456', '905'],
    ['Card 4111 1111 1111 1111', '1111'],
    ['/home/jane/app/Cart.php', 'jane'],
]);

it('keeps ordinary error text', function (string $text) {
    expect(PersonalData::remove($text))->toBe($text);
})->with([
    'Call to undefined method App\Models\Order::ship()',
    'Allowed memory size of 134217728 bytes exhausted at 10:20:30',
    'vendor/laravel/framework/src/Illuminate/Database/Connection.php:826',
]);

it('bounds the length of everything', function () {
    $problem = IssueFixtures::problem(IssueFixtures::environment(), [
        'title' => str_repeat('a', 5000),
        'context' => [
            'message' => str_repeat('b', 500000),
            'trace' => array_fill(0, 500, ['file' => str_repeat('c', 5000), 'source' => 'x']),
        ],
    ]);

    expect(strlen(app(IssueWriter::class)->body($problem)))->toBeLessThan(20000)
        ->and(mb_strlen(app(IssueWriter::class)->title($problem)))->toBeLessThan(255)
        ->and(OutsideText::code(''))->toBe('`unknown`');
});
