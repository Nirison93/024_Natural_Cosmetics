<?php

namespace Tests\Feature;

use App\Models\CashDrawer;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Sale;
use App\Models\ShopExpense;
use App\Models\User;
use App\Services\CashDrawerSummaryService;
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

    public function test_summary_separates_cash_card_credit_and_cash_expenses(): void
    {
        $user = User::factory()->create();
        $customer = Customer::create([
            'name' => 'Credit Customer',
            'status' => '1',
        ]);

        $sale = Sale::create([
            'invoice_no' => 'INV-SUMMARY-001',
            'customer_id' => $customer->id,
            'user_id' => $user->id,
            'total_amount' => 600,
            'discount' => 0,
            'net_amount' => 600,
            'paid_amount' => 300,
            'balance' => 300,
            'sale_date' => now()->toDateString(),
            'type' => 1,
        ]);

        Income::create([
            'sale_id' => $sale->id,
            'source' => 'Sale - INV-SUMMARY-001',
            'amount' => 100,
            'income_date' => now()->toDateString(),
            'payment_type' => 0,
            'transaction_type' => 'sale',
        ]);
        Income::create([
            'sale_id' => $sale->id,
            'source' => 'Sale - INV-SUMMARY-001',
            'amount' => 200,
            'income_date' => now()->toDateString(),
            'payment_type' => 1,
            'transaction_type' => 'sale',
        ]);

        Expense::create([
            'title' => 'Cash expense',
            'amount' => 20,
            'expense_date' => now()->toDateString(),
            'payment_type' => 0,
            'user_id' => $user->id,
        ]);
        ShopExpense::create([
            'expense_date' => now()->toDateString(),
            'expense_reason' => 'Other',
            'amount' => 10,
            'payment_method' => 'Cash',
            'added_by' => $user->id,
        ]);

        $summary = app(CashDrawerSummaryService::class)->buildForPeriod(
            $user->id,
            now()->subMinute(),
            now()->addMinute(),
            100
        );

        $this->assertSame(100.0, $summary['opening_balance']);
        $this->assertSame(100.0, $summary['cash_sales']);
        $this->assertSame(200.0, $summary['card_sales']);
        $this->assertSame(300.0, $summary['customer_credit']);
        $this->assertSame(30.0, $summary['cash_expenses']);
        $this->assertSame(170.0, $summary['expected_balance']);
    }
}
