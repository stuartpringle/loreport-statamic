<?php

namespace LorePort\Statamic\Tests;

use Illuminate\Support\Facades\Http;
use LorePort\Statamic\ServiceProvider;
use LorePort\Statamic\Settings;
use LorePort\Statamic\Signups\RetryQueue;
use Statamic\Facades\Addon;
use Statamic\Testing\AddonTestCase;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

abstract class TestCase extends AddonTestCase
{
    use PreventsSavingStacheItemsToDisk;

    protected string $addonServiceProvider = ServiceProvider::class;

    protected array $lists = [
        ['id' => 'list_fantasy', 'name' => 'Fantasy readers', 'double_opt_in' => true, 'consent_text' => 'Yes, email me about new books.', 'color' => '#cfe3ff'],
        ['id' => 'list_arc', 'name' => 'ARC team', 'double_opt_in' => false, 'consent_text' => null, 'color' => '#fde2e4'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'loreport.api_key' => 'lp_test',
            'loreport.api_url' => 'https://loreport.test',
        ]);
        @unlink(app(RetryQueue::class)->path());
        $this->signupAnswer = ['outcome' => 'pending_confirmation'];

        // Antlers keeps the known tag names in a static property; in a test
        // process it can hold a list from before this addon's tag was added.
        (new \ReflectionProperty(\Statamic\View\Antlers\Language\Analyzers\NodeTypeAnalyzer::class, 'environmentDetails'))->setValue(null, null);
    }

    protected function tearDown(): void
    {
        @unlink(app(RetryQueue::class)->path());
        \LorePort\Statamic\Connection::forget();
        Addon::get(Settings::PACKAGE)?->settings()->delete();

        parent::tearDown();
    }

    /**
     * Renders Antlers as a template file, the way a site's templates run.
     * (Antlers::parse() treats its string as user content, which may only use
     * a short list of allowed tags.)
     */
    protected function antlers(string $template, array $data = []): string
    {
        $dir = sys_get_temp_dir().'/loreport-statamic-views';
        @mkdir($dir, 0775, true);
        $name = 't'.md5($template);
        file_put_contents("{$dir}/{$name}.antlers.html", $template);
        \Illuminate\Support\Facades\View::addLocation($dir);

        return view($name, $data)->render();
    }

    protected function settings(array $values): void
    {
        Addon::get(Settings::PACKAGE)->settings()->set($values)->save();
    }

    /** What the fake POST /signups answers: a body, or an HTTP error status. */
    protected array|int $signupAnswer = ['outcome' => 'pending_confirmation'];

    /**
     * Fakes LorePort. Call it again to change the signup answer: Http::fake()
     * keeps the first matching stub, so the answer is read when each request is made.
     */
    protected function fakeLorePort(array|int $signup = ['outcome' => 'pending_confirmation'], int $status = 201): void
    {
        $this->signupAnswer = $signup;
        $this->signupStatus = $status;

        static $faked = [];
        if (isset($faked[spl_object_id($this->app)])) {
            return;
        }
        $faked[spl_object_id($this->app)] = true;

        Http::fake([
            'loreport.test/api/v1/lists' => fn () => Http::response(['data' => $this->lists]),
            'loreport.test/api/v1/signups' => fn () => is_int($this->signupAnswer)
                ? Http::response(['error' => ['code' => 'server_error', 'message' => 'Down']], $this->signupAnswer)
                : Http::response(['data' => []] + $this->signupAnswer, $this->signupStatus),
        ]);
    }

    protected int $signupStatus = 201;
}
