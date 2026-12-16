<?php

namespace Tests\Feature;

use App\Models\ShopExpense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopExpenseTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_shop_expense_can_be_added_with_a_custom_reason(): void
    {
        $user = User::factory()->create(['role' => 0]);

        $response = $this->actingAs($user)->post(route('shop-expenses.store'), [
            'expense_date' => '2026-12-14',
            'expense_reason' => 'Other',
            'other_reason' => 'Emergency plumbing',
            'amount' => '125.50',
            'payment_method' => 'Cash',
            'description' => 'Repair near the wash area',
        ]);

        $response->assertRedirect(route('shop-expenses.index'));
        $this->assertDatabaseHas('shop_expenses', [
            'expense_reason' => 'Emergency plumbing',
            'amount' => '125.50',
            'payment_method' => 'Cash',
            'added_by' => $user->id,
        ]);
    }

    public function test_invalid_shop_expense_values_are_rejected(): void
    {
        $user = User::factory()->create(['role' => 0]);

        $response = $this->actingAs($user)->from(route('shop-expenses.index'))
            ->post(route('shop-expenses.store'), [
                'expense_date' => '2026-12-14',
                'expense_reason' => 'Utility Bills',
                'amount' => '0',
                'payment_method' => 'Bitcoin',
            ]);

        $response->assertSessionHasErrors(['amount', 'payment_method']);
        $this->assertSame(0, ShopExpense::count());
    }
}
