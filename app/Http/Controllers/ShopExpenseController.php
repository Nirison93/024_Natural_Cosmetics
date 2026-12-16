<?php

namespace App\Http\Controllers;

use App\Models\CompanyInformation;
use App\Models\ShopExpense;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class ShopExpenseController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d|after_or_equal:start_date',
            'expense_reason' => 'nullable|string|max:150',
        ]);

        $defaultStartDate = now()->startOfMonth()->toDateString();
        $defaultEndDate = now()->toDateString();
        $startDate = $validated['start_date'] ?? $defaultStartDate;
        $endDate = $validated['end_date'] ?? $defaultEndDate;
        $reasonFilter = $validated['expense_reason'] ?? '';

        $filteredExpenses = ShopExpense::query()
            ->whereBetween('expense_date', [$startDate, $endDate])
            ->when($reasonFilter !== '', fn ($query) => $query->where('expense_reason', $reasonFilter));

        $expenses = (clone $filteredExpenses)
            ->with('addedBy:id,name')
            ->orderByDesc('expense_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (ShopExpense $expense) => [
                'id' => $expense->id,
                'expense_date' => $expense->expense_date->format('Y-m-d'),
                'expense_reason' => $expense->expense_reason,
                'description' => $expense->description,
                'amount' => $expense->amount,
                'added_by' => $expense->addedBy?->name,
            ]);

        $expenseReasons = array_values(array_unique(array_merge(
            ShopExpense::REASONS,
            ShopExpense::query()->distinct()->orderBy('expense_reason')->pluck('expense_reason')->all()
        )));

        return Inertia::render('ShopExpenses/Index', [
            'expenses' => $expenses,
            'totalExpenses' => number_format((float) (clone $filteredExpenses)->sum('amount'), 2, '.', ''),
            'expenseReasons' => $expenseReasons,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'expense_reason' => $reasonFilter,
            ],
            'defaultFilters' => [
                'start_date' => $defaultStartDate,
                'end_date' => $defaultEndDate,
            ],
            'today' => now()->toDateString(),
            'currency' => CompanyInformation::first()?->currency ?? 'Rs.',
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validateExpense($request);
        $validated['expense_reason'] = $this->resolvedReason($validated);
        unset($validated['other_reason']);
        $validated['added_by'] = Auth::id();

        ShopExpense::create($validated);

        return redirect()->route('shop-expenses.index')->with('success', 'Shop expense added successfully.');
    }

    public function update(Request $request, ShopExpense $shopExpense)
    {
        $validated = $this->validateExpense($request);
        $validated['expense_reason'] = $this->resolvedReason($validated);
        unset($validated['other_reason']);

        $shopExpense->update($validated);

        return redirect()->route('shop-expenses.index')->with('success', 'Shop expense updated successfully.');
    }

    public function destroy(ShopExpense $shopExpense)
    {
        $shopExpense->delete();

        return redirect()->route('shop-expenses.index')->with('success', 'Shop expense deleted successfully.');
    }

    private function validateExpense(Request $request): array
    {
        return $request->validate([
            'expense_date' => 'required|date_format:Y-m-d',
            'expense_reason' => ['required', 'string', 'in:' . implode(',', ShopExpense::REASONS)],
            'other_reason' => 'required_if:expense_reason,Other|nullable|string|max:150',
            'description' => 'nullable|string',
            'amount' => 'required|numeric|gt:0|decimal:0,2|max:9999999999.99',
        ]);
    }

    private function resolvedReason(array $validated): string
    {
        return $validated['expense_reason'] === 'Other'
            ? trim($validated['other_reason'])
            : $validated['expense_reason'];
    }
}
