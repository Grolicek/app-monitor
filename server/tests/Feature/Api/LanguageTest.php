<?php

declare(strict_types=1);

use App\Core\Contracts\SystemSection;
use App\Core\Languages;
use App\Core\ModuleRegistry;
use App\Http\Api\Support\ModuleConfig;
use App\Modules\Checks\CheckRunner;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Lang;
use Tests\Feature\Api\Office;

/** @return list<string> */
function translations(): array
{
    return array_values(array_diff(Languages::codes(), ['en']));
}

beforeEach(function () {
    $this->office = Office::open();
    $this->actingAs($this->office->user);
    $this->speak = function (string $locale): void {
        $this->office->user->update(['locale' => $locale]);
    };
});

it('names the fields of a form in the language of the person', function (string $locale, array $expected) {
    ($this->speak)($locale);

    $errors = $this->postJson($this->office->url('channels'), [
        'type' => 'mail', 'name' => 'Team', 'config' => ['addresses' => ['ok@example.com', 'wrong', 'OK@example.com']],
    ])->assertUnprocessable()->json('errors');
    $errors += $this->postJson($this->office->url('projects'), ['platform' => 'laravel', 'name' => str_repeat('x', 101)])->json('errors');
    $errors += $this->postJson($this->office->url('members'), ['email' => 'x', 'role' => 'owner'])->json('errors');

    expect($errors)->toMatchArray($expected);
})->with([
    'English' => ['en', [
        'config.addresses.1' => ['Enter every email address in the format name@example.com'],
        'config.addresses.0' => ['Email address 1 is there twice'],
        'name' => ['Project name must have 100 characters or fewer'],
        'email' => ['Enter the email address in the format name@example.com'],
    ]],
    'Slovak' => ['sk', [
        'config.addresses.1' => ['Zadajte každú e-mailovú adresu v tvare meno@example.com'],
        'config.addresses.0' => ['E-mailová adresa 1: hodnota sa opakuje'],
        'name' => ['Názov projektu: počet znakov môže byť najviac 100'],
        'email' => ['Zadajte e-mailovú adresu v tvare meno@example.com'],
    ]],
]);

it('names a limit and a missing value', function () {
    ($this->speak)('sk');
    $url = $this->office->url("environments/{$this->office->environment->id}");

    $this->patchJson($url, ['limits' => ['silence_minutes' => 'x']])
        ->assertJsonPath('errors', ['limits.silence_minutes' => ['Mlčiaca služba, kritické: zadajte číslo']]);
    $this->patchJson($url, ['limits' => ['unknown' => 1]])->assertJsonPath('errors', ['limits.unknown' => ['Tento limit neexistuje.']]);
    $this->postJson($this->office->url('channels'), ['type' => 'webhook', 'name' => 'Hook', 'config' => ['url' => 'https://example.com']])
        ->assertJsonPath('message', 'Vyplňte: Podpisový kľúč');
});

it('explains a refused test and other failures', function () {
    ($this->speak)('sk');
    Http::fake(['*' => Http::response('', 500)]);
    $channel = $this->office->workspace->channels()->create([
        'type' => 'webhook', 'name' => 'Hook', 'config' => ['url' => 'https://hooks.example.com/a', 'secret' => str_repeat('s', 20)],
    ]);

    $this->postJson($this->office->url("channels/{$channel->id}/test"))->assertJsonPath('message', 'Príjemca odpovedal stavovým kódom 500.');
    $this->getJson($this->office->url('problems/999'))->assertNotFound()->assertJsonPath('message', 'Toto neexistuje alebo k tomu nemáte prístup.');
    $this->getJson('/api/v1/nowhere')->assertNotFound()->assertJsonPath('message', 'Toto neexistuje alebo k tomu nemáte prístup.');
});

it('speaks to a guest in the language of the browser', function () {
    auth()->logout();
    $login = fn (string $language) => $this->postJson('/login', ['email' => 'nobody@example.com', 'password' => 'x'], ['Accept-Language' => $language]);

    $login('sk')->assertJsonPath('errors.email.0', 'E-mailová adresa alebo heslo nie sú správne');
    $login('xx, en;q=0.5')->assertJsonPath('errors.email.0', 'The email address or the password is not correct');
    $this->getJson($this->office->url('overview'), ['Accept-Language' => 'sk'])->assertUnauthorized()->assertJsonPath('message', 'Na pokračovanie sa prihláste.');
});

it('leaves the answers for machines as they are', function () {
    ($this->speak)('sk');

    $this->postJson('/api/v1/ingest/events', [], ['Authorization' => 'Bearer wrong', 'Accept-Language' => 'sk'])
        ->assertUnauthorized()->assertJsonPath('message', 'The environment token is not valid.');
});

it('keeps the errors of background work in the language of the workspace', function () {
    Http::fake(['*' => Http::response('', 500)]);
    $workspace = $this->office->workspace;
    $workspace->update(['locale' => 'sk']);
    $check = $this->office->environment->checks()->create(['type' => 'http', 'name' => 'Home', 'config' => ['url' => 'https://example.com']]);

    app(CheckRunner::class)->run($check->fresh());

    expect($check->fresh()->last_summary)->toBe('Odpoveď má stavový kód 500, očakávaný je 200.')->and(app()->getLocale())->toBe('en');
});

it('finds the closest language somebody reads', function (array $wanted, string $found) {
    expect(Languages::bestFor($wanted))->toBe($found);
})->with([
    'exact' => [['sk'], 'sk'],
    'with a region' => [['sk_SK', 'en_US'], 'sk'],
    'the first known one' => [['xx_XX', 'en_GB', 'sk'], 'en'],
    'a close one' => [['cs_CZ', 'en'], 'sk'],
    'none' => [['xx'], 'en'],
]);

it('falls back to the language of the server', function () {
    config(['monitor.defaults.locale' => 'sk']);

    expect(Languages::bestFor(['xx']))->toBe('sk');
});

it('knows a language only from the list', function () {
    $this->putJson('/user/profile-information', ['name' => 'Eve', 'email' => $this->office->user->email, 'locale' => 'xx'])
        ->assertJsonValidationErrorFor('locale');
    $this->patchJson($this->office->url('settings'), ['locale' => 'xx'])->assertJsonValidationErrorFor('locale');
});

it('has every sentence of the code in each language', function () {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS));
    $used = [];

    foreach ($files as $file) {
        preg_match_all("/__\\(\\s*'([A-Z][^']*)'/", (string) file_get_contents((string) $file), $matches);
        array_push($used, ...$matches[1]);
    }

    expect(count($used))->toBeGreaterThan(50);

    foreach (translations() as $language) {
        $own = json_decode((string) file_get_contents(lang_path("{$language}.json")), true);
        expect(array_values(array_diff($used, array_keys($own))))->toBe([], $language);
    }
});

it('has every named text in each language', function () {
    foreach (translations() as $language) {
        foreach (glob(lang_path('en/*.php')) ?: [] as $path) {
            $file = basename($path, '.php');
            $english = Arr::dot(require $path);
            $translated = Arr::dot(require lang_path("{$language}/{$file}.php"));

            expect(array_keys($translated))->toBe(array_keys($english), "{$language}/{$file}");

            foreach ($english as $key => $text) {
                preg_match_all('/:[a-z]+/i', $text, $wanted);
                preg_match_all('/:[a-z]+/i', $translated[$key], $present);
                expect(array_values(array_unique(Arr::sort($present[0]))))->toBe(array_values(array_unique(Arr::sort($wanted[0]))), "{$language}/{$file}.{$key}");
            }
        }
    }
});

it('has a sentence and a name for every rule of a module', function () {
    foreach (Languages::codes() as $language) {
        foreach ([ModuleConfig::CHANNELS, ModuleConfig::CHECKS, ModuleConfig::ISSUE_TRACKERS, ModuleConfig::EXPORTERS, SystemSection::class] as $contract) {
            foreach (app(ModuleRegistry::class)->all($contract) as $module) {
                $names = $contract === SystemSection::class ? 'fields.system.'.$module::key() : 'fields.module';

                foreach ($module::rules() as $field => $rules) {
                    $field = $contract === SystemSection::class ? explode('.', $field)[0] : $field;
                    expect(array_key_exists($field, Lang::get($names, [], $language)))->toBeTrue($field);

                    foreach (array_filter($rules, is_string(...)) as $rule) {
                        $name = explode(':', $rule)[0];
                        expect($name === 'nullable' || Lang::hasForLocale("validation.{$name}", $language))->toBeTrue($name);
                    }
                }
            }
        }
    }
});
