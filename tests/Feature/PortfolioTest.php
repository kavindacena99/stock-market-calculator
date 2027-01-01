<?php

namespace Tests\Feature;

use App\Http\Requests\EntryRequest;
use App\Ledger;
use App\Models\Security;
use App\Models\Trade;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PortfolioTest extends TestCase
{
    private User $owner;

    private Security $security;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() == 'sqlite') {
            $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        } else {
            $this->assertSame('ledger_test', DB::connection()->getDatabaseName());
        }
        $this->artisan('migrate')->assertSuccessful();
        DB::beginTransaction();
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner);
        $this->post('/securities', ['symbol' => 'jkh.n0000', 'company' => 'JKH'])->assertSessionHasNoErrors();
        $this->security = Security::sole();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function entry(int $quantity = 100, string $price = '19.40', string $fees = '21.73', string $side = 'BUY'): array
    {
        return compact('quantity', 'price', 'fees', 'side') + ['sequence' => 1, 'day' => '2024-01-10', 'token' => (string) Str::uuid(), 'mode' => 'total', 'status' => 'confirmed', 'security_id' => $this->security->id];
    }

    private function position(): array
    {
        return app(Ledger::class)->replay($this->owner->id, '1.12')['positions'][$this->security->id];
    }

    public function test_lifecycle(): void
    {
        foreach (['/', '/new', '/prices', '/securities', '/settings', '/closed'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->post('/trades', $this->entry())->assertSessionHasNoErrors();
        $this->post('/trades', $this->entry(125, '19.00', '26.62'))->assertSessionHasNoErrors();
        $this->get('/trades')->assertOk()->assertSee('1961.73')->assertSee('2401.62');
        $this->get('/holdings')->assertOk()->assertSee('225')->assertSee('4,363.35');
        $this->assertSame('19.3926666667', (string) Ledger::round($this->position()['average'], 10));
        $this->post('/trades', $this->entry(75, '20', '16.80', 'SELL'))->assertSessionHasNoErrors();
        $sale = Trade::latest('id')->first();
        $this->assertEquals('1483.20', $sale->net);
        $this->get('/trades/'.$sale->id)->assertOk();
        $this->get('/trades/'.$sale->id.'/edit')->assertOk();
        $this->get('/')->assertSee('1 missing');
        foreach (['2024-02-01T12:00' => '18.30', '2024-01-01T12:00' => '20'] as $observed => $price) {
            $this->post('/prices', ['security_id' => $this->security->id, 'price' => $price, 'observed_at' => $observed, 'source' => 'Test', 'kind' => 'Official close'])->assertSessionHasNoErrors();
        }
        $p = $this->position();
        foreach (['quantity' => 150, 'cost' => '2908.90', 'realized' => '28.75', 'market' => '2745', 'estimated' => '30.74', 'liquidation' => '2714.26', 'before' => '-163.90', 'after' => '-194.64', 'return' => '-6.69'] as $key => $value) {
            $this->assertSame(0, bccomp((string) Ledger::round($p[$key]), $value, 2), $key);
        }
        $this->get('/')->assertOk()->assertSee('-165.89')->assertSee('Official close');
        $this->get('/holdings?csv=1')->assertStreamed()->assertDownload('holdings.csv');
        $this->post('/settings', ['rate' => '0.5', 'compact' => 1])->assertSessionHasNoErrors();
        $this->assertEquals('16.80', $sale->fresh()->fees);
        $this->post('/trades', $this->entry(150, '20', '0', 'SELL'))->assertSessionHasNoErrors();
        $this->assertEquals(0, $this->position()['quantity']);
        $this->assertEquals('0', (string) Ledger::round($this->position()['cost'], 0));
        $this->get('/closed')->assertSee('JKH.N0000');
        $this->post('/trades', $this->entry(2, '5', '0'))->assertSessionHasNoErrors();
        $this->assertEquals(5, (string) $this->position()['average']);
        $this->assertEquals(119.85, (string) $this->position()['realized']);
    }

    public function test_replay_and_isolation(): void
    {
        $buy = $this->entry();
        $this->post('/trades', $buy);
        $this->post('/trades', $buy);
        $this->assertDatabaseCount('trades', 1);
        $this->post('/trades', $this->entry());
        $sell = $this->entry(150, '20', '0', 'SELL');
        $this->post('/trades', ['day' => '2024-01-09'] + $sell)->assertSessionHasErrors('quantity');
        $this->post('/trades', $sell)->assertSessionHasNoErrors();
        $this->post('/trades', $this->entry(51, '20', '0', 'SELL'))->assertSessionHasErrors('quantity');
        $id = Trade::first()->id;
        $this->post('/trades/'.$id, $this->entry(49))->assertSessionHasErrors('quantity');
        $this->post('/void/'.$id)->assertSessionHasErrors('quantity');
        $this->assertDatabaseCount('audits', 3);
        $this->assertEquals(100, Trade::find($id)->quantity);
        $this->post('/securities/'.$this->security->id.'/delete')->assertSessionHasErrors();
        $this->post('/securities/'.$this->security->id.'/archive');
        $this->post('/trades', $this->entry())->assertSessionHasErrors();
        $this->post('/void/'.Trade::latest('id')->first()->id)->assertSessionHasNoErrors();
        $this->assertEquals(200, $this->position()['quantity']);
        $this->actingAs(User::factory()->create());
        $this->get('/trades/'.$id)->assertForbidden();
        $this->get('/holdings')->assertDontSee('JKH.N0000');
        $this->post('/trades', $buy)->assertSessionHasErrors('security_id');
    }

    public function test_components_and_export(): void
    {
        $data = ['mode' => 'breakdown', 'status' => 'estimated', 'items' => array_fill_keys(EntryRequest::COMPONENTS, '0.005'), 'reference' => '=TEST'] + $this->entry();
        $this->post('/trades', $data)->assertSessionHasNoErrors();
        $this->post('/trades', $this->entry(1, '20', '1', 'SELL'))->assertSessionHasNoErrors();
        $this->get('/trades?side=BUY')->assertSee('1,940.06');
        $csv = $this->get('/trades?side=BUY&csv=1')->streamedContent();
        $this->assertStringContainsString("'=TEST", $csv);
        $this->assertStringContainsString('1940.00,0.06,1940.06', $csv);
        $this->post('/trades', $this->entry(1, '1', '2', 'SELL'))->assertSessionHasErrors('fees');
        $this->post('/trades', $this->entry(1, '1', '-1'))->assertSessionHasErrors('fees');
    }

    public function test_mysql_owner_lock_excludes_a_competing_writer(): void
    {
        if (DB::getDriverName() != 'mysql') {
            $this->markTestSkipped('Requires MySQL');
        }
        DB::commit();
        try {
            $this->post('/trades', $this->entry())->assertSessionHasNoErrors();
            config(['database.connections.rival' => config('database.connections.mysql')]);
            $rival = DB::connection('rival');
            $rival->statement('SET SESSION innodb_lock_wait_timeout=1');
            $blocked = false;
            DB::listen(function ($event) use ($rival, &$blocked) {
                if ($event->connectionName != 'mysql' || ! str_contains(strtolower($event->sql), 'for update') || ! str_contains($event->sql, 'users')) {
                    return;
                }
                try {
                    $rival->transaction(fn () => $rival->table('users')->where('id', $this->owner->id)->lockForUpdate()->first());
                } catch (QueryException $error) {
                    $this->assertEquals(1205, $error->errorInfo[1]);
                    $blocked = true;
                }
            });
            $sale = $this->entry(80, '20', '0', 'SELL');
            $this->post('/trades', $sale)->assertSessionHasNoErrors();
            $this->assertTrue($blocked);
            $this->post('/trades', ['token' => (string) Str::uuid()] + $sale)->assertSessionHasErrors('quantity');
            $this->assertEquals(20, $this->position()['quantity']);
        } finally {
            $id = $this->owner->id;
            foreach (['audits', 'trades', 'securities', 'users'] as $table) {
                DB::table($table)->where($table == 'users' ? 'id' : 'user_id', $id)->delete();
            }
            DB::beginTransaction();
        }
    }
}
