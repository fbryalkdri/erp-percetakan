<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\Services\BankAccounts;
use Composer\Autoload\ClassLoader;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use RuntimeException;
use Tests\TestCase;

class BankAccountsAutoloadTest extends TestCase
{
    use LazilyRefreshDatabase;

    private ?string $autoloadFixture = null;

    public function createApplication(): Application
    {
        $fixture = tempnam(__DIR__.'/../../storage/framework/testing', 'bank-autoload-');
        if ($fixture === false) {
            throw new RuntimeException('Unable to create the isolated autoload fixture.');
        }
        $this->autoloadFixture = $fixture;
        file_put_contents($fixture, "<?php\n");
        foreach (ClassLoader::getRegisteredLoaders() as $loader) {
            $loader->addClassMap([BankAccounts::class => $fixture]);
        }

        return parent::createApplication();
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            if ($this->autoloadFixture !== null && is_file($this->autoloadFixture)) {
                unlink($this->autoloadFixture);
            }
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_bank_pages_and_creation_work_when_the_host_has_a_stale_service_classmap(): void
    {
        $this->withoutExceptionHandling();
        $this->assertFileExists(app_path('Services/BankAccounts.php'));
        config(['contoh.banks' => []]);
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create(['event_date' => null]);

        foreach ([
            route('orders.create'),
            route('orders.edit', $order),
            route('bank-accounts.index'),
            route('invoices.combined', ['orders' => [$order->id]]),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        $this->postJson(route('bank-accounts.store'), [
            'name' => 'Bank contoh',
            'account' => '00123456789',
            'holder' => 'Contoh contoh',
        ])->assertCreated();
        $this->get(route('orders.create'))->assertOk()->assertSee('00123456789');
    }
}
