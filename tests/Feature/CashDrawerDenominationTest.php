<?php

namespace Tests\Feature;

use App\Models\CashDrawer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashDrawerDenominationTest extends TestCase
{
    use RefreshDatabase;

    public function test_open_and_close_balances_are_calculated_from_saved_denomination_counts(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $openingCounts = [
            20 => 2,
            50 => 1,
            100 => 0,
            500 => 0,
            1000 => 0,
            2000 => 0,
            5000 => 0,
        ];

        $this->post(route('cash-drawer.open'), [
            'opening_denominations' => $openingCounts,
        ])->assertRedirect(route('sales.index'));

        $drawer = CashDrawer::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(90.0, (float) $drawer->opening_balance);
        $this->assertEquals($openingCounts, $drawer->opening_denominations);

        $closingCounts = [
            20 => 1,
            50 => 0,
            100 => 0,
            500 => 1,
            1000 => 0,
            2000 => 0,
            5000 => 0,
        ];

        $this->post(route('cash-drawer.close'), [
            'closing_denominations' => $closingCounts,
        ])->assertRedirect(route('sales.index'));

        $drawer->refresh();
        $this->assertSame(520.0, (float) $drawer->closing_balance);
        $this->assertEquals($closingCounts, $drawer->closing_denominations);
        $this->assertSame('closed', $drawer->status);
    }

    public function test_denomination_counts_must_be_non_negative_integers(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('cash-drawer.open'), [
            'opening_denominations' => [
                20 => 1.5,
                50 => 0,
                100 => 0,
                500 => 0,
                1000 => 0,
                2000 => 0,
                5000 => 0,
            ],
        ])->assertSessionHasErrors('opening_denominations.20');

        $this->assertDatabaseCount('cash_drawers', 0);
    }
}
