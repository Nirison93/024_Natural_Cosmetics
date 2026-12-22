<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Income;
use App\Models\Sale;
use App\Models\ShopExpense;
use Carbon\CarbonInterface;

class CashDrawerSummaryService
{
    public function buildForPeriod(
        int $userId,
        CarbonInterface $start,
        CarbonInterface $end,
        float $openingBalance = 0
    ): array {
        $cashSales = (float) Income::where('transaction_type', 'sale')
            ->where('payment_type', 0)
            ->whereHas('sale', fn ($query) => $query->where('user_id', $userId))
            ->whereBetween('created_at', [$start, $end])
            ->sum('amount');

        $cardSales = (float) Income::where('transaction_type', 'sale')
            ->where('payment_type', 1)
            ->whereHas('sale', fn ($query) => $query->where('user_id', $userId))
            ->whereBetween('created_at', [$start, $end])
            ->sum('amount');

        $customerCredit = (float) Sale::where('user_id', $userId)
            ->whereNotNull('customer_id')
            ->where('balance', '>', 0)
            ->whereBetween('created_at', [$start, $end])
            ->sum('balance');

        $cashExpenses = $this->cashExpensesForPeriod($userId, $start, $end);

        return $this->summary(
            $openingBalance,
            $cashSales,
            $cardSales,
            $customerCredit,
            $cashExpenses
        );
    }

    public function buildForDate(int $userId, string $date, float $openingBalance = 0): array
    {
        $cashSales = (float) Income::where('transaction_type', 'sale')
            ->where('payment_type', 0)
            ->whereHas('sale', fn ($query) => $query->where('user_id', $userId))
            ->whereDate('income_date', $date)
            ->sum('amount');

        $cardSales = (float) Income::where('transaction_type', 'sale')
            ->where('payment_type', 1)
            ->whereHas('sale', fn ($query) => $query->where('user_id', $userId))
            ->whereDate('income_date', $date)
            ->sum('amount');

        $customerCredit = (float) Sale::where('user_id', $userId)
            ->whereNotNull('customer_id')
            ->where('balance', '>', 0)
            ->whereDate('sale_date', $date)
            ->sum('balance');

        $cashExpenses = (float) Expense::where('user_id', $userId)
            ->whereDate('expense_date', $date)
            ->where('payment_type', 0)
            ->sum('amount');
        $cashExpenses += (float) ShopExpense::where('added_by', $userId)
            ->whereDate('expense_date', $date)
            ->where('payment_method', 'Cash')
            ->sum('amount');

        return $this->summary(
            $openingBalance,
            $cashSales,
            $cardSales,
            $customerCredit,
            $cashExpenses
        );
    }

    private function cashExpensesForPeriod(
        int $userId,
        CarbonInterface $start,
        CarbonInterface $end
    ): float {
        $cashExpenses = (float) Expense::where('user_id', $userId)
            ->whereBetween('created_at', [$start, $end])
            ->where('payment_type', 0)
            ->sum('amount');
        $cashExpenses += (float) ShopExpense::where('added_by', $userId)
            ->whereBetween('created_at', [$start, $end])
            ->where('payment_method', 'Cash')
            ->sum('amount');

        return $cashExpenses;
    }

    private function summary(
        float $openingBalance,
        float $cashSales,
        float $cardSales,
        float $customerCredit,
        float $cashExpenses
    ): array {
        return [
            'opening_balance' => $openingBalance,
            'cash_sales' => $cashSales,
            'card_sales' => $cardSales,
            'customer_credit' => $customerCredit,
            'cash_expenses' => $cashExpenses,
            'sales_total' => $cashSales,
            'expected_balance' => $openingBalance + $cashSales - $cashExpenses,
        ];
    }
}
