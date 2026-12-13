<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Concerns\StandsInForAddonLicenceCheck;
use Tests\Feature\Concerns\WalksAdminPages;
use Tests\TestCase;

/**
 * Fills in and submits the forms of every admin page the way a browser would, inside a rolled
 * back transaction, and fails on any server error.
 */
class AdminFormsTest extends TestCase
{
    use DatabaseTransactions;
    use StandsInForAddonLicenceCheck;
    use WalksAdminPages;

    /** Actions that send messages, delete in bulk or write server configuration. */
    private const SKIP_ACTIONS = '#destroy|delete|bulk|send|newsletter|logout|clear-cache|import|upload|addons|'
        . 'system|update/step|otp|paytm|env_key|payment_method|google|facebook|test/email|test/sms#i';

    public function test_admin_forms_submit_without_a_server_error(): void
    {
        $this->skipUnlessAddonsAreInstalled();
        Mail::fake();
        Notification::fake();
        Http::fake();
        Artisan::shouldReceive('call')->andReturn(0);
        $this->standInForAddonLicenceCheck();
        $admin = User::where('user_type', 'admin')->firstOrFail();
        $failures = [];
        $log = [];

        foreach ($this->adminPageUrls() as $uri => $url) {
            foreach ($this->forms($this->render($admin, $url)) as [$action, $data]) {
                $path = parse_url($action, PHP_URL_PATH) ?? '';
                if ($path === '' || preg_match(self::SKIP_ACTIONS, $path)) {
                    continue;
                }
                $data = $this->completeProductFields($path, $data);
                // Demo mode stops the settings controller from writing server configuration.
                config(['app.demo_mode' => str_contains($path, 'business-settings') ? 'On' : 'Off']);
                session()->forget(['errors', 'flash_notification']);

                $level = ob_get_level();
                $response = $this->actingAs($admin)->from('/' . $url)->post($path, $data);
                while (ob_get_level() > $level) {
                    ob_end_clean();
                }

                $status = $response->getStatusCode();
                $errors = session('errors') ? session('errors')->all() : [];
                $messages = collect(session('flash_notification', []))->pluck('message')->all();
                $log[] = "$uri => $path [$status] " . implode(' | ', array_merge($errors, $messages));
                if ($status >= 500) {
                    $failures[] = "$uri => $path -> " . substr((string) optional($response->exception)->getMessage(), 0, 160)
                        . ' at ' . collect(optional($response->exception)->getTrace())->prepend(['file' => optional($response->exception)->getFile(), 'line' => optional($response->exception)->getLine()])
                            ->map(fn ($frame) => isset($frame['file']) && preg_match('#/(app/.+)$#', $frame['file'], $m) ? $m[1] . ':' . $frame['line'] : null)->filter()->first();
                }
            }
        }

        if (getenv('FORMS_LOG')) {
            file_put_contents(getenv('FORMS_LOG'), implode("\n", $log));
        }
        $this->assertGreaterThan(50, count($log));
        $this->assertSame([], $failures, implode("\n", $failures));
    }

    /** Categories are ticked in a JavaScript tree and prices start empty, so set them here. */
    private function completeProductFields(string $path, array $data): array
    {
        if (!preg_match('#/(products|digitalproducts|auction[_-]products?|wholesale-product)\b#', $path)) {
            return $data;
        }
        $category = DB::table('categories')->where('digital', str_contains($path, 'digital') ? 1 : 0)->value('id')
            ?? DB::table('categories')->value('id');

        return array_merge($data, [
            'category_ids' => [$category], 'category_id' => $category,
            'tags' => [null], 'unit_price' => 100, 'starting_bid' => 10, 'discount' => 0, 'current_stock' => 5,
        ]);
    }

    private function render(User $admin, string $url): string
    {
        $level = ob_get_level();
        $response = $this->actingAs($admin)->get('/' . $url . '?lang=en');
        while (ob_get_level() > $level) {
            ob_end_clean();
        }

        return $response->getStatusCode() === 200 ? (string) $response->getContent() : '';
    }

    /** @return iterable<array{0: string, 1: array}> action and filled in fields of each POST form */
    private function forms(string $html): iterable
    {
        if ($html === '') {
            return;
        }
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $xpath = new \DOMXPath($document);

        foreach ($xpath->query('//form') as $form) {
            if (strtolower($form->getAttribute('method')) !== 'post') {
                continue;
            }
            $pairs = [];
            $radios = [];
            foreach ($xpath->query('.//input[@name] | .//select[@name] | .//textarea[@name]', $form) as $field) {
                $name = $field->getAttribute('name');
                if ($field->nodeName === 'select') {
                    $value = $this->selected($xpath, $field);
                } elseif ($field->nodeName === 'textarea') {
                    $value = trim($field->textContent) !== '' ? $field->textContent : 'Audit text';
                } else {
                    $type = strtolower($field->getAttribute('type') ?: 'text');
                    if (in_array($type, ['file', 'submit', 'button'], true)
                        || ($type === 'checkbox' && !$field->hasAttribute('checked'))) {
                        continue;
                    }
                    if ($type === 'radio') {
                        if ($field->hasAttribute('checked') || !isset($radios[$name])) {
                            $radios[$name] = $field->getAttribute('value');
                        }
                        continue;
                    }
                    $value = $field->getAttribute('value');
                    if ($value === '' && $type !== 'hidden') {
                        $value = $this->sample($name, $type);
                    }
                }
                if ($value !== null) {
                    $pairs[] = urlencode($name) . '=' . urlencode($value);
                }
            }
            // A browser also sends the button that was clicked.
            $button = $xpath->query('.//button[@type="submit" and @name]', $form)->item(0);
            if ($button) {
                $pairs[] = urlencode($button->getAttribute('name')) . '=' . urlencode($button->getAttribute('value'));
            }
            foreach ($radios as $name => $value) {
                $pairs[] = urlencode($name) . '=' . urlencode($value);
            }
            parse_str(implode('&', $pairs), $data);
            unset($data['_token']);

            yield [$form->getAttribute('action'), $data];
        }
    }

    private function selected(\DOMXPath $xpath, \DOMElement $select): ?string
    {
        $chosen = $xpath->query('.//option[@selected]', $select)->item(0)
            ?? $xpath->query('.//option[@value and @value != ""]', $select)->item(0)
            ?? $xpath->query('.//option', $select)->item(0);

        if ($chosen) {
            return $chosen->getAttribute('value');
        }

        // A browser leaves an empty multiple select out altogether.
        return $select->hasAttribute('multiple') ? null : '';
    }

    private function sample(string $name, string $type): string
    {
        return match (true) {
            str_contains($name, 'date_range') => '01-01-2027 00:00:00 to 02-01-2027 00:00:00',
            str_contains($name, 'email') => 'audit-' . uniqid() . '@localhost.test',
            $type === 'password' || str_contains($name, 'password') => 'Secret12345!',
            $type === 'date' || str_contains($name, 'date') => '2027-01-01',
            $type === 'number' => '1',
            str_contains($name, 'phone') || str_contains($name, 'mobile') => '09' . random_int(10000000, 99999999),
            default => 'Audit ' . uniqid(),
        };
    }
}
