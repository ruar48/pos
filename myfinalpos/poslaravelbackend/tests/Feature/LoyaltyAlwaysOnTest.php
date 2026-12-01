<?php

use App\Models\User;
use App\Services\Pos\AppSettingsService;
use App\Support\PosHelpers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/*
| The loyalty program is locked on: a save that would switch it off (the
| tablets still show the switch) is refused, and no stored flag may stop
| points. Needs the MySQL POS schema; everything is rolled back.
*/

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! DB::getSchemaBuilder()->hasTable('orders')) {
        $this->markTestSkipped('Needs the MySQL POS schema.');
    }

    Mail::fake();
    config(['pos.require_token' => false]);
    DB::update('UPDATE app_settings SET loyalty_enabled = 1, loyalty_points_per_unit = 1, loyalty_spend_unit = 500');
    $this->admin = (int) DB::table('users')->insertGetId([
        'full_name' => 'ZZTEST admin',
        'username' => 'zztest_'.uniqid(),
        'email' => 'zztest_'.uniqid().'@example.test',
        'password_hash' => password_hash('x', PASSWORD_BCRYPT),
        'role' => 'admin',
        'status' => 1,
    ]);
    // What a tablet sends back: the settings it loaded, edited.
    $this->tabletSave = fn (array $changes) => $this->postJson('/pos_app/settings.php', array_merge(
        app(AppSettingsService::class)->read(),
        ['actor_user_id' => $this->admin],
        $changes,
    ));
});

test('a tablet turning loyalty off is refused and nothing is saved', function (mixed $off) {
    $before = (array) DB::table('app_settings')->first();

    ($this->tabletSave)(['loyalty_enabled' => $off, 'currency_symbol' => 'ZZ'])
        ->assertStatus(422)
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'The Loyalty Program cannot be turned off. Settings were not saved.');

    expect((array) DB::table('app_settings')->first())->toBe($before);
})->with([false, 0, '0', 'false']);

test('a tablet setting the rate to 0 points is refused', function () {
    ($this->tabletSave)(['loyalty_points_per_unit' => 0])->assertStatus(422);

    expect((int) DB::table('app_settings')->value('loyalty_points_per_unit'))->toBe(1);
});

test('a tablet can still save its other settings', function () {
    ($this->tabletSave)(['loyalty_spend_unit' => 600])->assertOk()->assertJsonPath('data.loyalty_enabled', true);

    expect((float) DB::table('app_settings')->value('loyalty_spend_unit'))->toBe(600.0);
});

test('the admin loyalty page refuses switching off too', function () {
    $user = User::find($this->admin);
    $this->actingAs($user)->withoutMiddleware()
        ->postJson('/pos/loyalty/settings', ['loyalty_enabled' => false, 'loyalty_points_per_unit' => 1, 'loyalty_spend_unit' => 500])
        ->assertStatus(422);

    expect((int) DB::table('app_settings')->value('loyalty_enabled'))->toBe(1);
});

test('points are still earned when the stored flag is off', function () {
    DB::update('UPDATE app_settings SET loyalty_enabled = 0, loyalty_points_per_unit = 0');
    $customer = (int) DB::table('customers')->insertGetId(['customer_name' => 'ZZTEST '.uniqid(), 'order_type' => 'Retail']);
    DB::table('loyalty_cards')->insert([
        'customer_id' => $customer, 'card_number' => 'ZZT-'.uniqid(), 'points' => 0, 'tier' => 'Bronze', 'status' => 'Active',
    ]);

    PosHelpers::awardLoyaltyPoints($customer, 23400.0);

    expect((int) DB::table('loyalty_cards')->where('customer_id', $customer)->value('points'))->toBe(46)
        ->and(app(AppSettingsService::class)->read()['loyalty_enabled'])->toBeTrue();
});
