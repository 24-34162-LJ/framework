<?php

/*
 * FILE PURPOSE
 * File   : tests/Feature/ForecastingPageTest.php
 * Feature: Testing - Forecasting
 * Purpose: The forecasting page and dashboard card show the machine learning model's forecast (saved by
 *          `php artisan forecast:ml`) with real shipment history: cancelled and archived shipments are left
 *          out, new customers wait for more data, the CSV export works, and without a saved forecast the
 *          page asks for one. There is no demo mode and no outside service.
 */

namespace Tests\Feature;

use App\Http\Controllers\Admin\ForecastingController;
use App\Models\User;
use App\Services\Forecast\MlForecast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CreatesNotificationTables;
use Tests\TestCase;

class ForecastingPageTest extends TestCase
{
    use CreatesNotificationTables;

    private User $admin;

    private string $mlFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createNotificationTables();
        Schema::table('shipments', function (Blueprint $table): void {
            $table->string('current_status', 40)->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->dateTime('created_at')->nullable();
        });
        Schema::create('containers', function (Blueprint $table): void {
            $table->increments('container_id');
            $table->unsignedInteger('shipment_id');
            $table->string('size_type', 10)->nullable();
        });
        $this->admin = User::query()->findOrFail(DB::table('users')->insertGetId([
            'full_name' => 'Admin', 'email' => 'admin@example.com', 'role' => 'admin', 'status' => 'active',
        ]));

        // A regular customer: 3 shipments every month for the last 12 full months, one 40 ft container each.
        $steady = DB::table('clients')->insertGetId(['client_name' => 'Steady Imports']);
        $start = CarbonImmutable::now()->startOfMonth();
        for ($m = 1; $m <= 12; $m++) {
            for ($i = 0; $i < 3; $i++) {
                $id = $this->shipment($steady, $start->subMonths($m)->addDays($i + 2));
                DB::table('containers')->insert(['shipment_id' => $id, 'size_type' => '40HC']);
            }
        }
        // Left out of the counts: a cancelled and an archived shipment.
        $this->shipment($steady, $start->subMonth()->addDays(10), 'cancelled');
        $this->shipment($steady, $start->subMonth()->addDays(11), 'in_transit', now());

        // A new customer: only 2 shipments so far.
        $new = DB::table('clients')->insertGetId(['client_name' => 'Brand New Co']);
        $this->shipment($new, $start->subMonth()->addDays(3));
        $this->shipment($new, $start->subMonth()->addDays(4));

        // The model's saved forecast for this month, kept in a temporary file (never the real one).
        $this->mlFile = tempnam(sys_get_temp_dir(), 'mlf');
        $this->app->instance(MlForecast::class, new MlForecast($this->mlFile));
        app(MlForecast::class)->save([
            'target_month' => $start->format('Y-m'), 'model' => 'XGBoost',
            'test_metrics' => ['MAE' => 2.9], 'current_system_test_metrics' => ['MAE' => 3.34],
            'predictions' => [(string) $steady => 2.9, (string) $new => 0.4],
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->mlFile);
        parent::tearDown();
    }

    private function shipment(int $clientId, CarbonImmutable $at, string $status = 'delivered', $archivedAt = null): int
    {
        static $n = 0;

        return DB::table('shipments')->insertGetId([
            'client_id' => $clientId, 'reference_no' => 'AST-'.(++$n), 'current_status' => $status,
            'archived_at' => $archivedAt, 'created_at' => $at->format('Y-m-d H:i:s'),
        ]);
    }

    public function test_the_page_forecasts_real_shipments_without_any_api_or_demo(): void
    {
        Http::preventStrayRequests();

        $this->actingAs($this->admin)->get(route('admin.forecasting'))
            ->assertOk()
            ->assertSeeText('forecast: about 3 shipments')
            ->assertSee('Steady Imports')
            ->assertSee('truck trips')
            ->assertSee('1 customer has not enough data yet')
            ->assertSee('Brand New Co')
            ->assertSee('Machine learning model (XGBoost)')
            ->assertSee('13% better than the old formula')
            ->assertDontSee('Likely range')
            ->assertDontSee('Demo')
            ->assertDontSee('demo=1', false);
    }

    public function test_the_dashboard_card_data(): void
    {
        $card = app(ForecastingController::class)->summary();

        $this->assertEqualsWithDelta(3.3, $card['total']['next'], 0.01, 'the total is the model\'s forecast for every customer');
        $this->assertSame(2.9, $card['rows'][0]['next']);
        $this->assertEquals(3, $card['rows'][0]['recent_avg'], 'cancelled and archived shipments are not counted');
        $this->assertSame('Steady Imports', $card['rows'][0]['name']);
        $this->assertSame(3, $card['total']['containers'], 'one 40 ft container per shipment');
        $this->assertArrayNotHasKey('demo', $card);
    }

    public function test_csv_export(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.forecasting.export'));

        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('ALL CUSTOMERS', $csv);
        $this->assertStringContainsString('Steady Imports', $csv);
        $this->assertStringContainsString('"Brand New Co","Not enough data yet (2 of 6 shipments)"', $csv);
        $this->assertStringContainsString('"Steady Imports",3,0,2.9,-3', $csv);
    }

    public function test_without_a_saved_forecast_the_page_asks_for_one(): void
    {
        // a forecast for last month does not count
        app(MlForecast::class)->save(['target_month' => CarbonImmutable::now()->subMonth()->format('Y-m'), 'model' => 'XGBoost', 'predictions' => ['1' => 5]]);

        $this->actingAs($this->admin)->get(route('admin.forecasting'))
            ->assertOk()
            ->assertSee('No machine learning forecast for')
            ->assertSee('php artisan forecast:ml')
            ->assertDontSee('Steady Imports');
        $this->assertNull(app(ForecastingController::class)->summary()['total']);
    }
}
