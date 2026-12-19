<?php

namespace App\Http\Controllers;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SalesProduct;
use App\Models\Customer;
use App\Models\Income;
use App\Models\CompanyInformation;
use App\Models\ProductMovement;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Type;
use App\Models\BillSetting;
use App\Models\Discount;
use App\Models\Quotation;
use App\Models\CashDrawer;
use App\Models\Expense;
use App\Models\ShopExpense;
use App\Services\BatchInventoryService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;

class SaleController extends Controller
{

      public function index(BatchInventoryService $batchInventory)
    {
          $today = Carbon::today()->toDateString();
        $userId = Auth::id();

        // Generate next invoice number
        $lastSale = Sale::latest('id')->first();
        $billSetting = BillSetting::latest('id')->first();

        $nextInvoiceNo = $lastSale ? 'INV-' . str_pad($lastSale->id + 1, 6, '0', STR_PAD_LEFT) : 'INV-000001';

        // Total quantity sold per product (all-time, excluding returns), used to
        // show the best-selling products first in the POS product list.
        $productSoldQuantities = DB::table('sales_products')
            ->where('is_return', false)
            ->selectRaw('product_id, SUM(quantity) as total_qty')
            ->groupBy('product_id')
            ->pluck('total_qty', 'product_id');

        $products = Product::select('id', 'name', 'barcode', 'product_search_code', 'purchase_price', 'retail_price', 'wholesale_price', 'market_price', 'shop_quantity', 'shop_low_stock_margin', 'image', 'brand_id', 'category_id', 'type_id', 'discount_id', 'sales_unit_id', 'batch_tracking_enabled', 'expiry_date_required')

            ->with(['brand:id,name', 'category:id,name', 'type:id,name', 'discount:id,name,value,type','salesUnit:id,name'])
            ->orderBy('name')
            ->get()
            ->each(function ($product) use ($productSoldQuantities) {
                $product->total_sold = (int) ($productSoldQuantities[$product->id] ?? 0);
            })
            ->sortByDesc('total_sold')
            ->values();

        $products->each(function ($product) use ($batchInventory) {
            if ($product->batch_tracking_enabled) {
                $product->setAttribute('shop_quantity', $batchInventory->sellableQuantity($product));
            }
        });

    $customers = Customer::select('id', 'name', 'phone_number', 'credit_limit', 'status')
    ->orderBy('id', 'desc')
    ->get()
    ->map(function ($customer) {
        $sales = Sale::where('customer_id', $customer->id)
            ->latest('sale_date')
            ->latest('id')
            ->limit(10)
            ->get(['id', 'invoice_no', 'sale_date', 'net_amount', 'paid_amount', 'balance']);

        $creditUsed = (float) Sale::where('customer_id', $customer->id)
            ->where('balance', '>', 0)
            ->sum('balance');

        $creditLimit = (float) ($customer->credit_limit ?? 0);

        $customer->setAttribute('credit_used', round($creditUsed, 2));
        $customer->setAttribute('credit_available', round(max(0, $creditLimit - $creditUsed), 2));
        $customer->setAttribute('credit_history', $sales);

        return $customer;
    });

        $brands = Brand::select('id', 'name')
            ->orderBy('id', 'desc')
            ->get();

        // Total quantity sold per category (all-time, excluding returns), used to
        // rank the POS category sidebar with the best-selling categories first.
        $categorySoldQuantities = DB::table('sales_products')
            ->join('products', 'sales_products.product_id', '=', 'products.id')
            ->where('sales_products.is_return', false)
            ->whereNotNull('products.category_id')
            ->selectRaw('products.category_id as category_id, SUM(sales_products.quantity) as total_qty')
            ->groupBy('products.category_id')
            ->pluck('total_qty', 'category_id');

        $categories = Category::with('parent')
            ->select('id', 'name', 'parent_id')
            ->get()
            ->each(function ($category) use ($categorySoldQuantities) {
                $category->total_sold = (int) ($categorySoldQuantities[$category->id] ?? 0);
            })
            ->sortByDesc('total_sold')
            ->values();

        $types = Type::select('id', 'name')
            ->orderBy('id', 'desc')
            ->get();

        $discounts = Discount::select('id', 'name')
            ->orderBy('id', 'desc')
            ->get();

        $currencySymbol  = CompanyInformation::first();

        $cashDrawer = CashDrawer::where('user_id', $userId)
            ->where('status', 'open')
            ->orderByDesc('opened_at')
            ->first();

        if ($cashDrawer && $cashDrawer->opened_at) {
            $salesTotal = (float) Sale::where('user_id', $userId)
                ->whereBetween('created_at', [$cashDrawer->opened_at, now()])
                ->sum('net_amount');

            $cashExpenses = (float) Expense::where('user_id', $userId)
                ->whereBetween('created_at', [$cashDrawer->opened_at, now()])
                ->where('payment_type', 0)
                ->sum('amount');
            $cashExpenses += (float) ShopExpense::where('added_by', $userId)
                ->whereBetween('created_at', [$cashDrawer->opened_at, now()])
                ->where('payment_method', 'Cash')
                ->sum('amount');
        } else {
            $salesTotal = (float) Sale::where('user_id', $userId)
                ->whereDate('sale_date', $today)
                ->sum('net_amount');

            $cashExpenses = (float) Expense::where('user_id', $userId)
                ->whereDate('expense_date', $today)
                ->where('payment_type', 0)
                ->sum('amount');
            $cashExpenses += (float) ShopExpense::where('added_by', $userId)
                ->whereDate('expense_date', $today)
                ->where('payment_method', 'Cash')
                ->sum('amount');
        }

        $openingBalance = $cashDrawer ? (float) $cashDrawer->opening_balance : 0;
        $expectedBalance = $openingBalance + $salesTotal - $cashExpenses;
        $difference = $cashDrawer && $cashDrawer->closing_balance !== null
            ? (float) $cashDrawer->closing_balance - $expectedBalance
            : null;

        // Get quotations for conversion to sales (status = 1 only)
        $quotations = Quotation::select('id', 'quotation_no', 'quotation_date', 'total_amount', 'discount', 'customer_id', 'type')
            ->where('status', 1)
            ->with(['customer:id,name', 'products.product:id,name'])
            ->orderBy('id', 'desc')
            ->get()
            ->map(function ($quotation) {
                return [
                    'id' => $quotation->id,
                    'quotation_no' => $quotation->quotation_no,
                    'quotation_date' => $quotation->quotation_date,
                    'total_amount' => $quotation->total_amount,
                    'discount' => $quotation->discount,
                    'customer_id' => $quotation->customer_id,
                    'customer_name' => $quotation->customer->name ?? 'Walk-in',
                    'customer_type' => $quotation->type == 2 ? 'wholesale' : 'retail',
                    'items' => $quotation->products->map(function ($item) {
                        return [
                            'product_id' => $item->product_id,
                            'product_name' => $item->product->name ?? 'Unknown Product',
                            'quantity' => $item->quantity,
                            'price' => $item->price,
                        ];
                    }),
                ];
            });
        return Inertia::render('Sales/Index', [
            'invoice_no' => $nextInvoiceNo,
            'customers' => $customers,
            'products' => $products,
            'brands' => $brands,
            'categories' => $categories,
            'types' => $types,
            'billSetting' => $billSetting,
            'discounts' => $discounts,
            'currencySymbol' => $currencySymbol,
            'quotations' => $quotations,
            'cashDrawer' => $cashDrawer,
            'cashDrawerSummary' => [
                'sales_total' => $salesTotal,
                'cash_expenses' => $cashExpenses,
                'expected_balance' => $expectedBalance,
                'difference' => $difference,
            ],
        ]);
    }

    public function store(Request $request, BatchInventoryService $batchInventory)
    {

        $today = Carbon::today()->toDateString();
        $todayDrawer = CashDrawer::where('user_id', Auth::id())
            ->where('status', 'open')
            ->orderByDesc('opened_at')
            ->first();

        if (!$todayDrawer || $todayDrawer->status !== 'open') {
            return back()->withErrors([
                'cash_drawer' => 'Opening balance is required before creating invoices.',
            ]);
        }



        $request->validate([
            'invoice_no' => 'required|unique:sales,invoice_no',
            'customer_type' => 'required|in:retail,wholesale',
            'price_type' => 'sometimes|in:purchase,wholesale,retail',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|gt:0',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.original_price' => 'nullable|numeric|min:0',
            'items.*.discountApplied' => 'sometimes|boolean',
            'discount' => 'nullable|numeric|min:0',
            'custom_discount_type' => 'nullable|in:fixed,percentage',
            'custom_discount_value' => 'nullable|numeric|min:0',
            'customer_id' => 'nullable|exists:customers,id',
            'payments' => 'required|array|min:1',
            'payments.*.payment_type' => 'required|in:0,1,2',
            'payments.*.amount' => 'required|numeric|min:0.01',
        ]);

        try {
            DB::beginTransaction();

            $lockedProducts = Product::whereIn(
                'id',
                collect($request->items)->pluck('product_id')->unique()
            )
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $requestedQuantities = collect($request->items)
                ->groupBy('product_id')
                ->map(fn ($items) => (float) $items->sum('quantity'));

            foreach ($requestedQuantities as $productId => $requestedQuantity) {
                $product = $lockedProducts->get((int) $productId);

                if (!$product) {
                    throw ValidationException::withMessages([
                        'items' => 'A selected product could not be found.',
                    ]);
                }

                if ($product->batch_tracking_enabled) {
                    $available = $batchInventory->sellableQuantity($product);
                    if ($requestedQuantity > $available + 0.00001) {
                        throw ValidationException::withMessages([
                            'items' => "Insufficient unexpired batch stock for {$product->name}. Available: " . number_format($available, 2),
                        ]);
                    }
                } else {
                    $available = (float) $product->shop_quantity;
                    if ($requestedQuantity > $available + 0.00001) {
                        throw ValidationException::withMessages([
                            'items' => "Insufficient stock for {$product->name}. Available: " . number_format($available, 2),
                        ]);
                    }
                }
            }

            // Calculate totals
            $totalAmount = collect($request->items)->sum(function ($item) {
                return $item['price'] * $item['quantity'];
            });

            $discountType = $request->input('custom_discount_type', 'fixed');
            $discountValue = (float) $request->input(
                'custom_discount_value',
                $request->discount ?? 0
            );

            $discount = $discountType === 'percentage'
                ? $totalAmount * (min($discountValue, 100) / 100)
                : $discountValue;
            $discount = round(max(0, min($discount, $totalAmount)), 2);
            $netAmount = round($totalAmount - $discount, 2);

            // Cash and card payments reduce the amount paid now.
            // Credit payments are recorded separately and remain the customer's balance.
            $cashPayments = collect($request->payments)
                ->where('payment_type', 0)
                ->sum(fn ($payment) => round((float) $payment['amount'], 2));
            $cardPayments = collect($request->payments)
                ->where('payment_type', 1)
                ->sum(fn ($payment) => round((float) $payment['amount'], 2));
            $creditPayments = collect($request->payments)
                ->where('payment_type', 2)
                ->sum(fn ($payment) => round((float) $payment['amount'], 2));
            $totalPaid = (float) $cashPayments + (float) $cardPayments;
            $balance = round($netAmount - $totalPaid, 2);

            if ((float) $cardPayments > $netAmount) {
                throw ValidationException::withMessages([
                    'payments' => 'Card payments cannot exceed the invoice amount.',
                ]);
            }

            if ((float) $cardPayments > $netAmount - (float) $cashPayments) {
                throw ValidationException::withMessages([
                    'payments' => 'Card payments cannot overlap with other payment amounts.',
                ]);
            }

            if ($creditPayments > 0) {
                if (!$request->customer_id) {
                    return back()->withErrors([
                        'customer_id' => 'Please select a customer before using Credit payment.',
                    ]);
                }

                Customer::findOrFail($request->customer_id);

                if ($creditPayments > $balance) {
                    return back()->withErrors([
                        'payments' => 'Credit amount cannot exceed the remaining balance.',
                    ]);
                }
            }

            // Convert customer_type to integer (1 = Retail, 2 = Wholesale)
            $type = $request->customer_type === 'wholesale' ? 2 : 1;

            // Create sale
            $sale = Sale::create([
                'invoice_no' => $request->invoice_no,
                'type' => $type,
                'price_type' => $request->input('price_type', $request->customer_type),
                'customer_id' => $request->customer_id ?: null,
                'user_id' => Auth::id(),
                'total_amount' => $totalAmount,
                'discount' => $discount,
                'net_amount' => $netAmount,
                'paid_amount' => $totalPaid,
                'balance' => $balance,
                'sale_date' => $request->sale_date,
            ]);

            // Create sale items and update stock
            // Proportionally distribute discount across all line items based on their subtotal
            foreach ($request->items as $item) {
                $lineTotal = $item['price'] * $item['quantity'];
                $originalUnitPrice = !empty($item['discountApplied'])
                    ? (float) ($item['original_price'] ?? $item['price'])
                    : (float) $item['price'];
                $productDiscountAmount = !empty($item['discountApplied'])
                    ? max(0, $originalUnitPrice - (float) $item['price']) * $item['quantity']
                    : 0;

                // Calculate proportional discount for this line item
                // Formula: (line_total / total_amount) * total_discount
                $lineDiscountAmount = $totalAmount > 0
                    ? ($lineTotal / $totalAmount) * $discount
                    : 0;

                // Net amount after discount for this line
                $lineNetAmount = $lineTotal - $lineDiscountAmount;

                // Calculate discounted unit price (actual price customer pays per unit)
                $discountedUnitPrice = $item['quantity'] > 0
                    ? $lineNetAmount / $item['quantity']
                    : $item['price'];

                $salesProduct = SalesProduct::create([
                    'sale_id' => $sale->id,
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'price' => round($discountedUnitPrice, 2), // Store discounted unit price
                    'original_price' => round($originalUnitPrice, 2),
                    'product_discount_amount' => round($productDiscountAmount, 2),
                    'total' => $lineTotal,
                    'discount_amount' => round($lineDiscountAmount, 2),
                    'net_amount' => round($lineNetAmount, 2),
                    'is_return' => false,
                ]);

                $product = $lockedProducts->get((int) $item['product_id']);
                if ($product->batch_tracking_enabled) {
                    $batchInventory->deductForSale(
                        $product,
                        $salesProduct,
                        (float) $item['quantity'],
                        $request->invoice_no
                    );
                } else {
                    $quantity = (float) $item['quantity'];
                    $quantityBefore = (float) $product->shop_quantity;
                    $quantityAfter = round($quantityBefore - $quantity, 2);

                    $product->shop_quantity = $quantityAfter;
                    $product->save();

                    ProductMovement::create([
                        'product_id' => $product->id,
                        'movement_type' => ProductMovement::TYPE_SALE,
                        'quantity' => -$quantity,
                        'reference' => $request->invoice_no,
                        'user_id' => Auth::id(),
                        'source_type' => SalesProduct::class,
                        'source_id' => $salesProduct->id,
                        'quantity_before' => $quantityBefore,
                        'quantity_after' => $quantityAfter,
                    ]);
                }
            }

            // Record only cash/card payments as income. Credit amounts remain as balances.
            foreach ($request->payments as $payment) {
                if ((int) $payment['payment_type'] === 2) {
                    continue;
                }

                $paymentAmount = (float) $payment['amount'];
                if ($paymentAmount <= 0) {
                    continue;
                }

                Income::create([
                    'sale_id' => $sale->id,
                    'source' => 'Sale - ' . $sale->invoice_no,
                    'amount' => $paymentAmount,
                    'income_date' => $request->sale_date,
                    'payment_type' => (int) $payment['payment_type'],
                    'transaction_type' => 'sale',
                ]);
            }

            // If a quotation was used, update its status to 0
            if ($request->has('quotation_id') && $request->quotation_id) {
                \App\Models\Quotation::where('id', $request->quotation_id)->update(['status' => 0]);
            }

            DB::commit();

            return redirect()->route('sales.index')
                ->with('success', 'Sale completed successfully! Invoice: ' . $sale->invoice_no);

        } catch (ValidationException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);
            $message = app()->environment('local')
                ? 'Sale failed: ' . $e->getMessage()
                : 'Sale failed. No stock changes were saved.';
            return back()->withErrors(['error' => $message]);
        }
    }


    public function creditBills(Request $request)
    {
        $search = trim((string) $request->input('search', ''));

        $customerIds = Sale::query()
            ->whereNotNull('customer_id')
            ->where(function ($query) {
                $query->where('balance', '>', 0)
                    ->orWhereHas('payments', function ($paymentQuery) {
                        $paymentQuery->where('transaction_type', 'credit_payment');
                    });
            })
            ->distinct()
            ->pluck('customer_id');

        $customersQuery = Customer::query()
            ->whereIn('id', $customerIds);

        if ($search !== '') {
            $customersQuery->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('phone_number', 'like', "%{$search}%");
            });
        }

        $customers = $customersQuery
            ->orderBy('name')
            ->get()
            ->map(function ($customer) {
                $sales = Sale::where('customer_id', $customer->id)
                    ->where(function ($query) {
                        $query->where('balance', '>', 0)
                            ->orWhereHas('payments', function ($paymentQuery) {
                                $paymentQuery->where('transaction_type', 'credit_payment');
                            });
                    })
                    ->with(['income', 'payments'])
                    ->orderByDesc('sale_date')
                    ->orderByDesc('id')
                    ->get()
                    ->map(function ($sale) {
                        $payments = $sale->payments
                            ->filter(function ($payment) {
                                return $payment->transaction_type === 'credit_payment'
                                    || (
                                        $payment->transaction_type === 'sale'
                                        && (int) $payment->payment_type !== 2
                                    );
                            })
                            ->map(function ($payment) {
                                return [
                                    'id' => $payment->id,
                                    'amount' => (float) $payment->amount,
                                    'payment_date' => optional($payment->income_date)->format('Y-m-d'),
                                    'method' => $payment->transaction_type === 'credit_payment'
                                        ? 'Credit payment'
                                        : ((int) $payment->payment_type === 1 ? 'Card' : 'Cash'),
                                ];
                            })
                            ->values();

                        return [
                            'id' => $sale->id,
                            'invoice_no' => $sale->invoice_no,
                            'sale_date' => optional($sale->sale_date)->format('Y-m-d'),
                            'net_amount' => (float) $sale->net_amount,
                            'paid_amount' => (float) $sale->paid_amount,
                            'balance' => (float) $sale->balance,
                            'payments' => $payments,
                        ];
                    });

                return [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'phone_number' => $customer->phone_number,
                    'outstanding' => round($sales->sum('balance'), 2),
                    'invoice_count' => $sales->count(),
                    'invoices' => $sales,
                ];
            })
            ->filter(fn($customer) => $customer['invoice_count'] > 0)
            ->values();

        $currencySymbol = CompanyInformation::first();

        return Inertia::render('Sales/CreditBills', [
            'customers' => $customers,
            'filters' => ['search' => $search],
            'currencySymbol' => $currencySymbol,
        ]);
    }

    public function payCreditBill(Request $request)
    {
        $validated = $request->validate([
            'sale_id' => 'required|integer|exists:sales,id',
            'amount' => 'required|numeric|gt:0',
            'payment_date' => 'required|date',
        ]);

        DB::transaction(function () use ($validated) {
            $sale = Sale::whereKey($validated['sale_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $balance = (float) $sale->balance;
            $amount = (float) $validated['amount'];

            if ($balance <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'This invoice has already been paid.',
                ]);
            }

            if ($amount > $balance) {
                throw ValidationException::withMessages([
                    'amount' => 'Payment amount cannot exceed the invoice balance.',
                ]);
            }

            $newPaidAmount = (float) $sale->paid_amount + $amount;
            $newBalance = max(0, $balance - $amount);

            $sale->update([
                'paid_amount' => round($newPaidAmount, 2),
                'balance' => round($newBalance, 2),
            ]);

            Income::create([
                'sale_id' => $sale->id,
                'source' => 'Credit Payment - ' . $sale->invoice_no,
                'amount' => round($amount, 2),
                'income_date' => $validated['payment_date'],
                'payment_type' => 0,
                'transaction_type' => 'credit_payment',
            ]);
        });

        return redirect()->back()->with('success', 'Credit payment recorded successfully.');
    }

    public function destroy(int $saleId, BatchInventoryService $batchInventory)
    {
        DB::transaction(function () use ($saleId, $batchInventory) {
            $sale = Sale::whereKey($saleId)
                ->with(['products.batchAllocations'])
                ->lockForUpdate()
                ->firstOrFail();

            if ((float) $sale->balance > 0.00001
                || !$sale->payments()->where('transaction_type', 'credit_payment')->exists()) {
                throw ValidationException::withMessages([
                    'sale' => 'Only fully paid credit bills can be deleted.',
                ]);
            }

            if ($sale->returns()->exists()) {
                throw ValidationException::withMessages([
                    'sale' => 'This bill cannot be deleted because it has return records.',
                ]);
            }

            $productIds = $sale->products->pluck('product_id')->unique()->sort()->values();
            $products = Product::whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($sale->products as $salesProduct) {
                $product = $products->get($salesProduct->product_id);
                if (!$product) {
                    continue;
                }

                $allocations = $salesProduct->batchAllocations;
                if ($allocations->isNotEmpty()) {
                    $allocatedQuantity = (float) $allocations->sum('quantity');
                    if (abs($allocatedQuantity - (float) $salesProduct->quantity) > 0.00001) {
                        throw ValidationException::withMessages([
                            'sale' => 'The bill stock allocation is incomplete and cannot be safely restored.',
                        ]);
                    }

                    foreach ($allocations as $allocation) {
                        $batch = \App\Models\ProductAvailableQuantity::whereKey(
                            $allocation->product_available_quantity_id
                        )->lockForUpdate()->first();

                        if (!$batch) {
                            throw ValidationException::withMessages([
                                'sale' => 'A stock batch for this bill could not be found.',
                            ]);
                        }

                        $before = (float) $batch->available_sales_quantity;
                        $batch->available_sales_quantity = round(
                            $before + (float) $allocation->quantity,
                            2
                        );
                        $batch->save();

                        $batchInventory->recordBatchMovement(
                            $product,
                            $batch,
                            ProductMovement::TYPE_STOCK_ADJUSTMENT,
                            (float) $allocation->quantity,
                            $sale->invoice_no . '-DELETED',
                            SalesProduct::class,
                            $salesProduct->id,
                            $before,
                            (float) $batch->available_sales_quantity,
                            'sale_deleted',
                            'Stock restored after deleting a fully paid credit bill.'
                        );
                    }

                    $batchInventory->syncSellableQuantity($product);
                    continue;
                }

                if ($product->batch_tracking_enabled) {
                    throw ValidationException::withMessages([
                        'sale' => 'The bill has no batch allocation, so its stock cannot be safely restored.',
                    ]);
                }

                $quantity = (float) $salesProduct->quantity;
                $before = (float) $product->shop_quantity;
                $product->shop_quantity = round($before + $quantity, 2);
                $product->save();

                ProductMovement::create([
                    'product_id' => $product->id,
                    'movement_type' => ProductMovement::TYPE_STOCK_ADJUSTMENT,
                    'quantity' => $quantity,
                    'reference' => $sale->invoice_no . '-DELETED',
                    'user_id' => Auth::id(),
                    'source_type' => SalesProduct::class,
                    'source_id' => $salesProduct->id,
                    'quantity_before' => $before,
                    'quantity_after' => (float) $product->shop_quantity,
                    'reason' => 'sale_deleted',
                    'notes' => 'Stock restored after deleting a fully paid credit bill.',
                ]);
            }

            $sale->payments()->delete();
            $sale->delete();
        });

        return redirect()->back()->with('success', 'Paid credit bill deleted successfully.');
    }


    private function getPaymentTypeName($type)
    {
        return ['Cash', 'Card',
       // 'Credit'
        ][$type] ?? 'Unknown';
    }


        public function salesHistory(Request $request)
        {
            $search = trim((string) $request->input('search', ''));

            $salesQuery = Sale::with([
                    'customer',
                    'user',
                    'products.product',
                    'payments',
                    'returns.products',
                    'returns.replacements',
                ]);

            if ($search !== '') {
                $salesQuery->where(function ($query) use ($search) {
                    $query->where('invoice_no', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($customerQuery) use ($search) {
                            $customerQuery->where('name', 'like', "%{$search}%");
                        });
                });
            }

            $sales = $salesQuery
                ->orderBy('created_at', 'desc')
                ->paginate(20)
                ->withQueryString();

            $billSetting = BillSetting::latest('id')->first();

            $currencySymbol  = CompanyInformation::first();


            // compute return impact
            $salesTransformed = $sales->through(function ($sale) {
                $returnedTotal = $sale->returns->sum(function ($ret) {
                    if ($ret->return_type == \App\Models\SalesReturn::TYPE_CASH_RETURN) {
                        return (float) ($ret->refund_amount ?? 0);
                    }
                    return $ret->products->sum(fn($p) => (float) ($p->total ?? 0));
                });
                $netAfterReturn = max(0, ($sale->net_amount ?? 0) - $returnedTotal);
                $payments = $sale->payments->map(function ($payment) {
                    return [
                        'payment_type' => (int) $payment->payment_type,
                        'amount' => (float) $payment->amount,
                    ];
                })->values();

                return [
                    'id' => $sale->id,
                    'invoice_no' => $sale->invoice_no,
                    'type' => $sale->type,
                    'price_type' => $sale->price_type,
                    'customer' => $sale->customer,
                    'products' => $sale->products,
                    'payments' => $payments,
                    'cash_paid' => round($payments->where('payment_type', 0)->sum('amount'), 2),
                    'card_paid' => round($payments->where('payment_type', 1)->sum('amount'), 2),
                    'total_amount' => $sale->total_amount,
                    'discount' => $sale->discount,
                    'net_amount' => $sale->net_amount,
                    'balance' => $sale->balance,
                    'sale_date' => optional($sale->sale_date)->format('Y-m-d'),
                    'returns_count' => $sale->returns->count(),
                    'returns_total' => round($returnedTotal, 2),
                    'net_after_return' => round($netAfterReturn, 2),
                ];
            });


            return Inertia::render('Sales/AllSales', [
                'sales' => $salesTransformed,
                'billSetting' => $billSetting,
                'currencySymbol' => $currencySymbol,
                'filters' => [
                    'search' => $search,
                ],
            ]);
        }




}
