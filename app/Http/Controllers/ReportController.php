<?php

namespace App\Http\Controllers;
use Inertia\Inertia;
use Illuminate\Http\Request;
use App\Models\Income;
use App\Models\Sale;
use App\Models\Product;
use App\Models\Expense;
use App\Models\ShopExpense;
use App\Models\Supplier;
use App\Models\GoodsReceivedNote;
use App\Models\GoodsReceivedNoteProduct;
use App\Models\GoodsReceivedNoteReturn;
use App\Models\CompanyInformation;
use App\Models\ProductMovement;
use App\Models\SalesProduct;
use App\Models\SalesReturnProduct;
use App\Models\CashDrawer;
use App\Models\User;
use App\Models\Brand;
use App\Models\Category;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Barryvdh\DomPDF\Facade\Pdf;
use Maatwebsite\Excel\Facades\Excel;
// use Maatwebsite\Excel\Facades\Excel;
// use App\Exports\SalesReportExport;
// use App\Exports\ProductStockExport;
// use App\Exports\ExpensesReportExport;

/**
 * ReportController
 *
 * Handles all reporting functionality for the JPOS system including:
 * - Income and sales reports with payment type breakdown
 * - Product stock and movement tracking
 * - Expense reports
 * - GRN (Goods Received Note) and GRN Return reports
 * - Export functionality (PDF and Excel/CSV)
 *
 * @package App\Http\Controllers
 */
class ReportController extends Controller
{
    /**
     * Cash drawer usage report by user and session.
     */
    public function cashDrawerReport(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->input('end_date', Carbon::now()->toDateString());
        $userId = $request->input('user_id');

        $sessionsQuery = CashDrawer::with('user:id,name')
            ->whereBetween('date', [$startDate, $endDate]);

        if (!empty($userId)) {
            $sessionsQuery->where('user_id', $userId);
        }

        $sessions = $sessionsQuery
            ->orderByDesc('date')
            ->orderByDesc('opened_at')
            ->paginate(20)
            ->withQueryString()
            ->through(function ($item) {
                return [
                    'id' => $item->id,
                    'user_name' => $item->user->name ?? 'N/A',
                    'date' => optional($item->date)->toDateString(),
                    'opening_balance' => (float) $item->opening_balance,
                    'closing_balance' => $item->closing_balance !== null ? (float) $item->closing_balance : null,
                    'opened_at' => optional($item->opened_at)?->format('Y-m-d H:i:s'),
                    'closed_at' => optional($item->closed_at)?->format('Y-m-d H:i:s'),
                    'status' => $item->status,
                    'duration_minutes' => ($item->opened_at && $item->closed_at)
                        ? $item->opened_at->diffInMinutes($item->closed_at)
                        : null,
                ];
            });

        $summaryQuery = CashDrawer::query()
            ->leftJoin('users', 'cash_drawers.user_id', '=', 'users.id')
            ->whereBetween('cash_drawers.date', [$startDate, $endDate]);

        if (!empty($userId)) {
            $summaryQuery->where('cash_drawers.user_id', $userId);
        }

        $userSummary = $summaryQuery
            ->groupBy('cash_drawers.user_id', 'users.name')
            ->select([
                'cash_drawers.user_id',
                'users.name as user_name',
                DB::raw('COUNT(*) as sessions_count'),
                DB::raw("SUM(CASE WHEN cash_drawers.status = 'open' THEN 1 ELSE 0 END) as open_sessions"),
                DB::raw("SUM(CASE WHEN cash_drawers.status = 'closed' THEN 1 ELSE 0 END) as closed_sessions"),
                DB::raw('SUM(cash_drawers.opening_balance) as total_opening'),
                DB::raw('SUM(COALESCE(cash_drawers.closing_balance, 0)) as total_closing'),
                DB::raw('MAX(cash_drawers.opened_at) as last_opened_at'),
            ])
            ->orderByDesc('sessions_count')
            ->get()
            ->map(function ($item) {
                return [
                    'user_name' => $item->user_name ?? 'N/A',
                    'sessions_count' => (int) $item->sessions_count,
                    'open_sessions' => (int) $item->open_sessions,
                    'closed_sessions' => (int) $item->closed_sessions,
                    'total_opening' => (float) $item->total_opening,
                    'total_closing' => (float) $item->total_closing,
                    'last_opened_at' => $item->last_opened_at ? Carbon::parse($item->last_opened_at)->format('Y-m-d H:i:s') : null,
                ];
            });

        $users = User::select('id', 'name')->orderBy('name')->get();
        $currencySymbol = CompanyInformation::first();

        return Inertia::render('Reports/CashDrawerReport', [
            'sessions' => $sessions,
            'userSummary' => $userSummary,
            'users' => $users,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'user_id' => $userId,
            ],
            'currencySymbol' => $currencySymbol,
        ]);
    }

    /**
     * Display the main reports dashboard
     *
     * Provides a comprehensive overview of business operations including:
     * - Income summary by payment type (Cash, Card, Credit)
     * - Sales summary by type (Retail, Wholesale) with returns adjustment
     * - Product stock levels
     * - Expense summary
     *
     * @param Request $request - Contains optional start_date and end_date filters
     * @return \Inertia\Response
     */
    public function index(Request $request)
    {
        // Get date range from request or default to current month
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));

        // Income summary by payment type
        $incomeSummary = Income::select(
                'payment_type',
                DB::raw('SUM(amount) as total_amount'),
                DB::raw('COUNT(*) as transaction_count')
            )
            ->whereBetween('income_date', [$startDate, $endDate])
            ->groupBy('payment_type')
            ->get()
            ->map(function ($item) {
                $paymentTypes = ['Cash', 'Card', 'Credit'];
                return [
                    'payment_type' => $item->payment_type,
                    'payment_type_name' => $paymentTypes[$item->payment_type] ?? 'Unknown',
                    'total_amount' => number_format($item->total_amount, 2),
                    'transaction_count' => $item->transaction_count,
                ];
            });

        // Total income for the period
        $totalIncome = Income::whereBetween('income_date', [$startDate, $endDate])
            ->sum('amount');

        // Detailed income list for the view (avoid undefined variable)
        $incomeList = Income::with(['user:id,name'])
            ->select('id', 'amount', 'income_date', 'payment_type', 'reference', 'user_id', 'description')
            ->whereBetween('income_date', [$startDate, $endDate])
            ->orderBy('income_date', 'desc')
            ->get()
            ->map(function ($item) {
                $paymentTypes = [0 => 'Cash', 1 => 'Card', 2 => 'Credit'];
                return [
                    'id' => $item->id,
                    'amount' => number_format($item->amount, 2),
                    'income_date' => $item->income_date,
                    'payment_type' => $item->payment_type,
                    'payment_type_name' => $paymentTypes[$item->payment_type] ?? 'Unknown',
                    'reference' => $item->reference ?? null,
                    'description' => $item->description ?? null,
                    'user_name' => $item->user->name ?? 'N/A',
                ];
            });

        // Sales summary with returns adjustment
        $salesSummary = Sale::select(
                'type',
                DB::raw('COUNT(*) as total_sales'),
                DB::raw('SUM(total_amount) as gross_total'),
                DB::raw('SUM(discount) as total_discount'),
                DB::raw('SUM(net_amount) as net_total'),
                DB::raw('SUM(balance) as total_balance')
            )
            ->whereBetween('sale_date', [$startDate, $endDate])
            ->groupBy('type')
            ->get()
            ->map(function ($item) use ($startDate, $endDate) {
                $types = [1 => 'Retail', 2 => 'Wholesale'];

                // Calculate total approved returns for this sale type
                $totalReturns = DB::table('sales_return')
                    ->join('sales', 'sales_return.sale_id', '=', 'sales.id')
                    ->join('sales_return_products', 'sales_return.id', '=', 'sales_return_products.sales_return_id')
                    ->where('sales.type', $item->type)
                    ->where('sales_return.status', 1) // Only approved returns
                    ->whereBetween('sales.sale_date', [$startDate, $endDate])
                    ->sum('sales_return_products.total');

                $grossTotal = $item->gross_total;
                $netTotal = $item->net_total;
                $netTotalAfterReturns = $netTotal - $totalReturns;

                return [
                    'type' => $item->type,
                    'type_name' => $types[$item->type] ?? 'Unknown',
                    'total_sales' => $item->total_sales,
                    'gross_total' => number_format($grossTotal, 2),
                    'total_discount' => number_format($item->total_discount, 2),
                    'net_total' => number_format($netTotal, 2),
                    'total_returns' => number_format($totalReturns, 2),
                    'net_total_after_returns' => number_format($netTotalAfterReturns, 2),
                    'total_balance' => number_format($item->total_balance, 2),
                ];
            });

        // Total sales count
        $totalSalesCount = Sale::whereBetween('sale_date', [$startDate, $endDate])->count();


           $currencySymbol  = CompanyInformation::first();
        // Products stock summary
        $productsStock = Product::select('id', 'name',   'qty', 'retail_price', 'wholesale_price')
            ->orderBy('name')
            ->get()
            ->map(function ($item) {
                return [
                    'id' => $item->id,
                    'name' => $item->name,

                    'stock' => $item->qty,
                    'retail_price' => number_format($item->retail_price, 2),
                    'wholesale_price' => number_format($item->wholesale_price, 2),
                    'stock_status' => $item->qty == 0 ? 'Out of Stock' : ($item->qty < 10 ? 'Low Stock' : 'In Stock'),
                ];
            });

        // Expenses summary by payment type
        $expensesSummary = Expense::select(
                'payment_type',
                DB::raw('SUM(amount) as total_amount'),
                DB::raw('COUNT(*) as transaction_count')
            )
            ->whereBetween('expense_date', [$startDate, $endDate])
            ->groupBy('payment_type')
            ->get()
            ->map(function ($item) {
                $paymentTypes = [0 => 'Cash', 1 => 'Card', 2 => 'Credit'];
                return [
                    'payment_type' => $item->payment_type,
                    'payment_type_name' => $paymentTypes[$item->payment_type] ?? 'Unknown',
                    'total_amount' => number_format($item->total_amount, 2),
                    'transaction_count' => $item->transaction_count,
                ];
            });

        // Total expenses for the period
        $totalExpenses = Expense::whereBetween('expense_date', [$startDate, $endDate])
            ->sum('amount');

        // Expenses list with relations
        $expensesList = Expense::with(['user:id,name', 'supplier:id,name'])
            ->select('id', 'title', 'amount', 'remark', 'expense_date', 'payment_type', 'user_id', 'supplier_id', 'reference')
            ->whereBetween('expense_date', [$startDate, $endDate])
            ->orderBy('expense_date', 'desc')
            ->get()
            ->map(function ($item) {
                $paymentTypes = [0 => 'Cash', 1 => 'Card', 2 => 'Credit'];
                return [
                    'id' => $item->id,
                    'title' => $item->title,
                    'remark' => $item->remark,
                    'amount' => number_format($item->amount, 2),
                    'expense_date' => $item->expense_date,
                    'payment_type' => $item->payment_type,
                    'payment_type_name' => $paymentTypes[$item->payment_type] ?? 'Unknown',
                    'reference' => $item->reference,
                    'user_name' => $item->user->name ?? 'N/A',
                    'supplier_name' => $item->supplier->name ?? 'N/A',
                ];
            });

        // Product-wise Sales and Returns Report
        $productSalesReport = Product::select('id', 'name', 'barcode')
            ->with([
                'salesProducts' => function($query) use ($startDate, $endDate) {
                    $query->select('id', 'product_id', 'quantity', 'price', 'total', 'sale_id')
                        ->whereHas('sale', function($q) use ($startDate, $endDate) {
                            $q->whereBetween('sale_date', [$startDate, $endDate]);
                        });
                },
                'returnProducts' => function($query) use ($startDate, $endDate) {
                    $query->select('id', 'product_id', 'quantity', 'price', 'total', 'sales_return_id')
                        ->whereHas('salesReturn', function($q) use ($startDate, $endDate) {
                            $q->whereBetween('return_date', [$startDate, $endDate])
                              ->where('status', 1); // Only approved returns
                        });
                }
            ])
            ->get()
            ->map(function ($product) {
                $totalSalesQty = $product->salesProducts->sum('quantity');
                $totalSalesAmount = $product->salesProducts->sum('total');
                $totalReturnsQty = $product->returnProducts->sum('quantity');
                $totalReturnsAmount = $product->returnProducts->sum('total');
                $netSalesQty = $totalSalesQty - $totalReturnsQty;
                $netSalesAmount = $totalSalesAmount - $totalReturnsAmount;

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'barcode' => $product->barcode,
                    'sales_quantity' => $totalSalesQty,
                    'sales_amount' => number_format($totalSalesAmount, 2),
                    'returns_quantity' => $totalReturnsQty,
                    'returns_amount' => number_format($totalReturnsAmount, 2),
                    'net_sales_quantity' => $netSalesQty,
                    'net_sales_amount' => number_format($netSalesAmount, 2),
                ];
            })
            ->filter(function ($item) {
                // Only show products that have sales or returns
                return $item['sales_quantity'] > 0 || $item['returns_quantity'] > 0;
            })
            ->values();

        return Inertia::render('Reports/Index', [
            'incomeSummary' => $incomeSummary,
            'salesSummary' => $salesSummary,
            'productsStock' => $productsStock,
            'expensesSummary' => $expensesSummary,
            'expensesList' => $expensesList,
            'productSalesReport' => $productSalesReport,
            'totalIncome' => number_format($totalIncome, 2),
            'totalExpenses' => number_format($totalExpenses, 2),
            'totalSalesCount' => $totalSalesCount,
            'currencySymbol' => $currencySymbol,
            'startDate' => $startDate,
            'endDate' => $endDate,
        ]);
    }

    /**
     * Export main dashboard report as PDF
     *
     * Generates a comprehensive PDF report containing income, sales,
     * and expense summaries for the specified date range.
     *
     * @param Request $request - Contains start_date and end_date parameters
     * @return \Illuminate\Http\Response PDF download
     */
   public function exportPdf(Request $request)
{
    $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
    $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));

    // Get currency from company information
    $currency = CompanyInformation::first()?->currency ?? 'Rs.';

    // Fetch detailed sales
    $sales = Sale::select('id', 'sale_date', 'type', 'total_amount', 'discount', 'net_amount', 'balance')
        ->whereBetween('sale_date', [$startDate, $endDate])
        ->orderBy('sale_date', 'desc')
        ->get();

    // Check if PDF class exists
    if (!class_exists(Pdf::class)) {
        return back()->with('error', 'PDF export not available. Install barryvdh/laravel-dompdf package.');
    }

    $pdf = Pdf::loadView('reports.Components.sales-pdf', [
        'sales' => $sales,
        'startDate' => $startDate,
        'endDate' => $endDate,
        'currency' => $currency,
    ]);

    return $pdf->download('sales-report-' . date('Y-m-d') . '.pdf');
}

    /**
     * Export main dashboard report as Excel/CSV
     *
     * Streams a CSV file containing detailed breakdown of:
     * - Income by payment type
     * - Sales by type with returns
     * - Expense summary
     *
     * @param Request $request - Contains start_date and end_date parameters
     * @return \Illuminate\Http\Response CSV stream download
     */
    public function exportExcel(Request $request)
    {

        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));

        $sales = Sale::select('id', 'sale_date', 'type', 'total_amount', 'discount', 'net_amount')
            ->whereBetween('sale_date', [$startDate, $endDate])
            ->orderBy('sale_date', 'desc')
            ->get();

        $currency = $request->input('currency', '');
        $filename = 'sales-report-' . date('Y-m-d') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $columns = ['Sale Date','Type','Total Amount','Discount','Net Amount'];

        $callback = function() use ($sales, $columns, $currency) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);
            // 1 = Retail, 2 = Wholesale
            $typeLabels = [1 => 'Retail', 2 => 'Wholesale'];
            foreach ($sales as $s) {
                fputcsv($file, [
                    $s->sale_date,
                    $typeLabels[$s->type] ?? $s->type,
                    ($currency ? $currency . ' ' : '') . $s->total_amount,
                    ($currency ? $currency . ' ' : '') . $s->discount,
                    ($currency ? $currency . ' ' : '') . $s->net_amount,
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Export product stock report as PDF
     *
     * Generates a PDF showing current stock levels for all products
     * with retail and wholesale pricing information.
     *
     * @return \Illuminate\Http\Response PDF download
     */
    public function exportProductStockPdf()
    {
        $productsStock = Product::with(['salesUnit:id,symbol,name'])
            ->orderBy('name')
            ->get()
            ->map(function($p) {
                return [
                    'name' => $p->name,
                    'shop_qty_display' => $p->shop_quantity . ' ' . ($p->salesUnit->symbol ?? $p->salesUnit->name ?? ''),
                ];
            });

        $currency = CompanyInformation::first()?->currency ?? 'Rs.';

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.Components.product-stock-pdf', [
                'productsStock' => $productsStock,
                'reportDate' => date('Y-m-d'),
                'currency' => $currency,
            ]);
            return $pdf->download('product-stock-report-' . date('Y-m-d') . '.pdf');
        }

        return back()->with('error', 'PDF export not available. Install barryvdh/laravel-dompdf package.');
    }

    /**
     * Export product stock report as Excel/CSV
     *
     * Streams a CSV file with columns:
     * Product Name, Quantity, Retail Price, Wholesale Price
     *
     * @return \Illuminate\Http\Response CSV stream download
     */
    public function exportProductStockExcel(Request $request)
    {
        $filters = $this->validatedStockReportFilters($request);
        $productsStock = $this->stockReportQuery($filters)
            ->orderBy('products.name')
            ->get()
            ->map(fn ($product) => $this->formatStockReportProduct($product));

        $filename = 'product-stock-report-' . date('Y-m-d') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $columns = [
            'Product Name',
            'SKU',
            'Category',
            'Brand',
            'Available Stock Qty',
            'Purchase Price (LKR)',
            'Retail Price (LKR)',
            'Wholesale Price (LKR)',
            'Discount',
            'Total Product Cost (LKR)',
            'Expected Retail Value (LKR)',
            'Total Sold Qty',
            'Item Sales Revenue (LKR)',
            'COGS (LKR)',
            'Profit (LKR)',
            'Stock Status',
        ];

        $callback = function() use ($productsStock, $columns) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);
            foreach ($productsStock as $p) {
                fputcsv($file, [
                    $p['name'],
                    $p['sku'],
                    $p['category_name'],
                    $p['brand_name'],
                    $p['shop_quantity'],
                    number_format($p['purchase_price'], 2, '.', ''),
                    number_format($p['retail_price'], 2, '.', ''),
                    number_format($p['wholesale_price'], 2, '.', ''),
                    $p['discount_display'],
                    number_format($p['total_product_cost'], 2, '.', ''),
                    number_format($p['total_expected_retail_value'], 2, '.', ''),
                    $p['total_sold_quantity'],
                    number_format($p['total_item_sales_revenue'], 2, '.', ''),
                    number_format($p['total_cogs'], 2, '.', ''),
                    number_format($p['total_profit'], 2, '.', ''),
                    $p['stock_status'],
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Export expenses report as PDF
     *
     * Generates a detailed PDF of all expenses within the specified
     * date range, including category breakdown and totals.
     *
     * @param Request $request - Contains start_date and end_date parameters
     * @return \Illuminate\Http\Response PDF download
     */
    public function exportExpensesPdf(Request $request)
    {
        // Commented out - requires barryvdh/laravel-dompdf package
        /*
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));

        $expensesList = Expense::with(['user:id,name', 'supplier:id,name'])
            ->select('id', 'title', 'amount', 'remark', 'expense_date', 'payment_type', 'user_id', 'supplier_id', 'reference')
            ->whereBetween('expense_date', [$startDate, $endDate])
            ->orderBy('expense_date', 'desc')
            ->get();

        $totalExpenses = $expensesList->sum('amount');

        $pdf = Pdf::loadView('reports.Components.expenses-pdf', [
            'expensesList' => $expensesList,
            'totalExpenses' => $totalExpenses,
            'startDate' => $startDate,
            'endDate' => $endDate,
        ]);

        return $pdf->download('expenses-report-' . date('Y-m-d') . '.pdf');
        */
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        $currency = CompanyInformation::first()?->currency ?? 'Rs.';

        $expensesList = Expense::with(['user:id,name', 'supplier:id,name'])
            ->select('id', 'title', 'amount', 'remark', 'expense_date', 'payment_type', 'user_id', 'supplier_id', 'reference')
            ->whereBetween('expense_date', [$startDate, $endDate])
            ->orderBy('expense_date', 'desc')
            ->get();

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.Components.expenses-pdf', [
                'expensesList' => $expensesList,
                'totalExpenses' => $expensesList->sum('amount'),
                'startDate' => $startDate,
                'endDate' => $endDate,
                'currency' => $currency,
            ]);
            return $pdf->download('expenses-report-' . date('Y-m-d') . '.pdf');
        }

        return back()->with('error', 'PDF export not available. Install barryvdh/laravel-dompdf package.');
    }

    /**
     * Export expenses report as Excel
     *
     * Generates an Excel file with expense details:
     * Date, Title, Supplier, Amount, Payment Type, Reference, Remark, User
     * Supports filtering by date range and supplier.
     *
     * @param Request $request - Contains start_date, end_date, and optional supplier_id parameters
     * @return \Illuminate\Http\Response Excel file download
     */
    public function exportExpensesExcel(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        $supplierId = $request->input('supplier_id');

        return Excel::download(
            new \App\Exports\ExpensesReportExport($startDate, $endDate, $supplierId),
            'supplierPaymentExpenses-report-' . date('Y-m-d') . '.xlsx'
        );
    }

    /**
     * Export income report as PDF
     *
     * Generates a PDF report with income details:
     * - Income by payment type (Cash, Card, Credit)
     * - Total amounts and transaction counts
     *
     * @param Request $request - Contains start_date and end_date parameters
     * @return \Illuminate\Http\Response PDF download
     */
    public function exportIncomePdf(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));

        $incomeSummary = Income::select(
                'payment_type',
                'transaction_type',
                DB::raw('SUM(amount) as total_amount'),
                DB::raw('COUNT(*) as transaction_count')
            )
            ->whereBetween('income_date', [$startDate, $endDate])
            ->groupBy('payment_type', 'transaction_type')
            ->get()
            ->map(function ($item) {
                $paymentTypes = ['Cash', 'Card', 'Credit'];
                return [
                    'payment_type' => $item->payment_type,
                    'payment_type_name' => $paymentTypes[$item->payment_type] ?? 'Unknown',
                    'transaction_type' => $item->transaction_type ?? 'N/A',
                    'total_amount' => $item->total_amount,
                    'transaction_count' => $item->transaction_count,
                ];
            });

        $totalIncome = Income::whereBetween('income_date', [$startDate, $endDate])
            ->sum('amount');

        $currencySymbol = CompanyInformation::first()?->currency ?? 'Rs.';

        if (class_exists(Pdf::class)) {
            $pdf = Pdf::loadView('reports.Components.income-pdf', [
                'incomeSummary' => $incomeSummary,
                'totalIncome' => $totalIncome,
                'startDate' => $startDate,
                'endDate' => $endDate,
                'currency' => $currencySymbol,
            ]);
            return $pdf->download('income-report-' . date('Y-m-d') . '.pdf');
        }

        return back()->with('error', 'PDF export not available. Install barryvdh/laravel-dompdf package.');
    }

    /**
     * Export income report as Excel/CSV
     *
     * Streams a CSV file with income details:
     * Payment Type, Amount, Transaction Count
     *
     * @param Request $request - Contains start_date and end_date parameters
     * @return \Illuminate\Http\Response CSV stream download
     */
    public function exportIncomeExcel(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        $currency = CompanyInformation::first()?->currency ?? 'Rs.';

        $incomeSummary = Income::select(
                'payment_type',
                DB::raw('SUM(amount) as total_amount'),
                DB::raw('COUNT(*) as transaction_count')
            )
            ->whereBetween('income_date', [$startDate, $endDate])
            ->groupBy('payment_type')
            ->get()
            ->map(function ($item) {
                $paymentTypes = ['Cash', 'Card', 'Credit'];
                return [
                    'payment_type' => $paymentTypes[$item->payment_type] ?? 'Unknown',
                    'total_amount' => $item->total_amount,
                    'transaction_count' => $item->transaction_count,
                ];
            });

        return response()->stream(function () use ($incomeSummary, $currency) {
            $handle = fopen('php://output', 'w');

            // CSV header
            fputcsv($handle, ['Payment Type', 'Amount', 'Transaction Count']);

            // CSV rows
            foreach ($incomeSummary as $income) {
                fputcsv($handle, [
                    $income['payment_type'],
                    $currency . ' ' . $income['total_amount'],
                    $income['transaction_count'],
                ]);
            }

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="income-report-' . date('Y-m-d') . '.csv"',
        ]);
    }

    /**
     * Export order history report PDF
     */
    public function exportSalesIncomePdf(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        $currency = $request->input('currency', CompanyInformation::first()?->currency ?? 'Rs.');

        $paymentTypes = ['Cash', 'Card', 'Credit'];

        // Fetch all income records with sale information
        $salesIncomeList = Income::with('sale.products')
            ->whereBetween('income_date', [$startDate, $endDate])
            ->orderBy('income_date', 'desc')
            ->orderBy('id', 'desc')
            ->get()
            ->map(function ($item) use ($paymentTypes) {
                $isReturn = in_array($item->transaction_type, ['product_return', 'cash_return']);
                $type = $isReturn ? 'Return' : 'Income';
                return [
                    'id' => $item->id,
                    'invoice_no' => $item->sale?->invoice_no ?? 'N/A',
                    'income_date' => $item->income_date,
                    'amount' => number_format($item->amount ?? 0, 2),
                    'discount' => number_format($this->getSalesIncomeDiscount($item, $isReturn), 2),
                    'type' => $type,
                    'is_return' => $isReturn,
                    'payment_type' => $item->payment_type,
                    'payment_type_name' => $paymentTypes[$item->payment_type] ?? 'Unknown',
                    'transaction_type' => $item->transaction_type ?? 'sale',
                ];
            });

        // Calculate totals
        $totalIncome = Income::whereBetween('income_date', [$startDate, $endDate])
            ->whereNotIn('transaction_type', ['product_return', 'cash_return'])
            ->sum('amount');

        $totalReturns = Income::whereBetween('income_date', [$startDate, $endDate])
            ->whereIn('transaction_type', ['product_return', 'cash_return'])
            ->sum('amount');

        $netIncome = $totalIncome - $totalReturns;

        $data = [
            'salesIncomeList' => $salesIncomeList,
            'totalIncome' => number_format($totalIncome, 2),
            'totalReturns' => number_format($totalReturns, 2),
            'netIncome' => number_format($netIncome, 2),
            'startDate' => $startDate,
            'endDate' => $endDate,
            'currency' => $currency,
        ];

        $pdf = PDF::loadView('pdf.sales-income-report', $data);
        return $pdf->download('sales-income-report-' . date('Y-m-d') . '.pdf');
    }

    /**
     * Export order history report as Excel/CSV
     */
    public function exportSalesIncomeExcel(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        $currency = $request->input('currency', CompanyInformation::first()?->currency ?? 'Rs.');

        $paymentTypes = ['Cash', 'Card', 'Credit'];

        // Fetch all income records with sale information
        $salesIncomeList = Income::with('sale.products')
            ->whereBetween('income_date', [$startDate, $endDate])
            ->orderBy('income_date', 'desc')
            ->orderBy('id', 'desc')
            ->get()
            ->map(function ($item) use ($paymentTypes) {
                $isReturn = in_array($item->transaction_type, ['product_return', 'cash_return']);
                $type = $isReturn ? 'Return' : 'Income';
                return [
                    'id' => $item->id,
                    'invoice_no' => $item->sale?->invoice_no ?? 'N/A',
                    'income_date' => $item->income_date,
                    'amount' => number_format($item->amount ?? 0, 2),
                    'discount' => number_format($this->getSalesIncomeDiscount($item, $isReturn), 2),
                    'type' => $type,
                    'is_return' => $isReturn,
                    'payment_type' => $item->payment_type,
                    'payment_type_name' => $paymentTypes[$item->payment_type] ?? 'Unknown',
                    'transaction_type' => $item->transaction_type ?? 'sale',
                ];
            });

        return response()->stream(function () use ($salesIncomeList, $currency) {
            $handle = fopen('php://output', 'w');

            // CSV header
            fputcsv($handle, ['Invoice No', 'Income Date', 'Discount', 'Amount', 'Type', 'Payment Type']);

            // CSV rows
            foreach ($salesIncomeList as $income) {
                fputcsv($handle, [
                    $income['invoice_no'],
                    $income['income_date'],
                    $currency . ' ' . $income['discount'],
                    $currency . ' ' . $income['amount'],
                    $income['type'],
                    $income['payment_type_name'],
                ]);
            }

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="sales-income-report-' . date('Y-m-d') . '.csv"',
        ]);
    }

    /**
     * Export product sales (by product) as PDF
     */
    public function exportProductSalesPdf(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        $currency = CompanyInformation::first()?->currency ?? 'Rs.';

        $productSalesReport = Product::select('id', 'name', 'barcode')
            ->with([
                'salesProducts' => function($query) use ($startDate, $endDate) {
                    $query->select('id', 'product_id', 'quantity', 'price', 'total', 'sale_id')
                        ->whereHas('sale', function($q) use ($startDate, $endDate) {
                            $q->whereBetween('sale_date', [$startDate, $endDate]);
                        });
                },
                'returnProducts' => function($query) use ($startDate, $endDate) {
                    $query->select('id', 'product_id', 'quantity', 'price', 'total', 'sales_return_id')
                        ->whereHas('salesReturn', function($q) use ($startDate, $endDate) {
                            $q->whereBetween('return_date', [$startDate, $endDate])
                              ->where('status', 1);
                        });
                }
            ])
            ->get()
            ->map(function ($product) {
                $totalSalesQty = $product->salesProducts->sum('quantity');
                $totalSalesAmount = $product->salesProducts->sum('total');
                $totalReturnsQty = $product->returnProducts->sum('quantity');
                $totalReturnsAmount = $product->returnProducts->sum('total');
                $netSalesQty = $totalSalesQty - $totalReturnsQty;
                $netSalesAmount = $totalSalesAmount - $totalReturnsAmount;
                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'barcode' => $product->barcode,
                    'sales_quantity' => $totalSalesQty,
                    'sales_amount' => number_format($totalSalesAmount, 2),
                    'returns_quantity' => $totalReturnsQty,
                    'returns_amount' => number_format($totalReturnsAmount, 2),
                    'net_sales_quantity' => $netSalesQty,
                    'net_sales_amount' => number_format($netSalesAmount, 2),
                ];
            })
            ->filter(function ($item) {
                return $item['sales_quantity'] > 0 || $item['returns_quantity'] > 0;
            })
            ->values();

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.Components.product-sales-pdf', [
                'productSalesReport' => $productSalesReport,
                'startDate' => $startDate,
                'endDate' => $endDate,
                'currency' => $currency,
            ]);
            return $pdf->download('product-sales-report-' . date('Y-m-d') . '.pdf');
        }

        return back()->with('error', 'PDF export not available. Install barryvdh/laravel-dompdf package.');
    }

    /**
     * Export product sales (by product) as CSV
     */
    public function exportProductSalesExcel(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        $currency = CompanyInformation::first()?->currency ?? 'Rs.';

        $productSalesReport = Product::select('id', 'name', 'barcode')
            ->with([
                'salesProducts' => function($query) use ($startDate, $endDate) {
                    $query->select('id', 'product_id', 'quantity', 'price', 'total', 'sale_id')
                        ->whereHas('sale', function($q) use ($startDate, $endDate) {
                            $q->whereBetween('sale_date', [$startDate, $endDate]);
                        });
                },
                'returnProducts' => function($query) use ($startDate, $endDate) {
                    $query->select('id', 'product_id', 'quantity', 'price', 'total', 'sales_return_id')
                        ->whereHas('salesReturn', function($q) use ($startDate, $endDate) {
                            $q->whereBetween('return_date', [$startDate, $endDate])
                              ->where('status', 1);
                        });
                }
            ])
            ->get()
            ->map(function ($product) {
                $totalSalesQty = $product->salesProducts->sum('quantity');
                $totalSalesAmount = $product->salesProducts->sum('total');
                $totalReturnsQty = $product->returnProducts->sum('quantity');
                $totalReturnsAmount = $product->returnProducts->sum('total');
                $netSalesQty = $totalSalesQty - $totalReturnsQty;
                $netSalesAmount = $totalSalesAmount - $totalReturnsAmount;
                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'barcode' => $product->barcode,
                    'sales_quantity' => $totalSalesQty,
                    'sales_amount' => $totalSalesAmount,
                    'returns_quantity' => $totalReturnsQty,
                    'returns_amount' => $totalReturnsAmount,
                    'net_sales_quantity' => $netSalesQty,
                    'net_sales_amount' => $netSalesAmount,
                    "currency" => $currency,
                ];
            })
            ->filter(function ($item) {
                return $item['sales_quantity'] > 0 || $item['returns_quantity'] > 0;
            })
            ->values();

        $filename = 'product-sales-report-' . date('Y-m-d') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $columns = ['ID','Name','Barcode','Sales Qty','Sales Amount','Returns Qty','Returns Amount','Net Qty','Net Amount'];

        $callback = function() use ($productSalesReport, $columns, $currency) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);
            foreach ($productSalesReport as $row) {
                fputcsv($file, [
                    $row['id'],
                    $row['name'],
                    $row['barcode'],
                    $row['sales_quantity'],
                    $currency . ' ' . $row['sales_amount'],
                    $row['returns_quantity'],
                    $currency . ' ' . $row['returns_amount'],
                    $row['net_sales_quantity'],
                    $currency . ' ' . $row['net_sales_amount'],
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    // Individual Report Pages

    /**
     * Display detailed sales report
     *
     * Shows sales data with filtering options:
     * - Date range
     * - Price type (Purchase/Wholesale/Retail)
     * Includes sales returns adjustment and balance tracking.
     *
     * @param Request $request - Contains filter parameters
     * @return \Inertia\Response
     */
    public function salesReport(Request $request)
    {
        $validated = $request->validate([
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d',
            'price_type' => 'nullable|in:all,purchase,wholesale,retail',
        ]);
        $startDate = $validated['start_date'] ?? Carbon::now()->startOfMonth()->format('Y-m-d');
        $endDate = $validated['end_date'] ?? Carbon::now()->format('Y-m-d');
        $priceTypeFilter = $validated['price_type'] ?? 'all';
        $currencySymbol = CompanyInformation::first();

        $applyPriceTypeFilter = function ($query) use ($priceTypeFilter) {
            if ($priceTypeFilter === 'purchase') {
                return $query->where('sales.price_type', 'purchase');
            }

            if ($priceTypeFilter === 'wholesale') {
                return $query->where(function ($query) {
                    $query->where('sales.price_type', 'wholesale')
                        ->orWhere(function ($query) {
                            $query->whereNull('sales.price_type')->where('sales.type', 2);
                        });
                });
            }

            if ($priceTypeFilter === 'retail') {
                return $query->where(function ($query) {
                    $query->where('sales.price_type', 'retail')
                        ->orWhere(function ($query) {
                            $query->whereNull('sales.price_type')->where('sales.type', 1);
                        });
                });
            }

            return $query;
        };

        // Income summary by payment type
        $incomeSummary = Income::select(
                'payment_type',
                DB::raw('SUM(amount) as total_amount'),
                DB::raw('COUNT(*) as transaction_count')
            )
            ->whereBetween('income_date', [$startDate, $endDate])
            ->groupBy('payment_type')
            ->get()
            ->map(function ($item) {
                $paymentTypes = ['Cash', 'Card', 'Credit'];
                return [
                    'payment_type' => $item->payment_type,
                    'payment_type_name' => $paymentTypes[$item->payment_type] ?? 'Unknown',
                    'total_amount' => number_format($item->total_amount, 2),
                    'transaction_count' => $item->transaction_count,
                ];
            });

        $totalIncome = Income::whereBetween('income_date', [$startDate, $endDate])->sum('amount');

        // Sales summary with returns
        $salesSummary = $applyPriceTypeFilter(Sale::select(
                'type',
                DB::raw('COUNT(*) as total_sales'),
                DB::raw('SUM(total_amount) as gross_total'),
                DB::raw('SUM(discount) as total_discount'),
                DB::raw('SUM(net_amount) as net_total'),
                DB::raw('SUM(balance) as total_balance')
            ))
            ->whereBetween('sale_date', [$startDate, $endDate])
            ->groupBy('type')
            ->get()
            ->map(function ($item) use ($startDate, $endDate, $applyPriceTypeFilter) {
                $types = [1 => 'Retail', 2 => 'Wholesale'];

                $returnsQuery = DB::table('sales_return')
                    ->join('sales', 'sales_return.sale_id', '=', 'sales.id')
                    ->join('sales_return_products', 'sales_return.id', '=', 'sales_return_products.sales_return_id')
                    ->where('sales.type', $item->type)
                    ->where('sales_return.status', 1)
                    ->whereBetween('sales.sale_date', [$startDate, $endDate]);
                $applyPriceTypeFilter($returnsQuery);
                $totalReturns = $returnsQuery->sum('sales_return_products.total');

                $netTotalAfterReturns = $item->net_total - $totalReturns;

                return [
                    'type' => $item->type,
                    'type_name' => $types[$item->type] ?? 'Unknown',
                    'total_sales' => $item->total_sales,
                    'gross_total' => number_format($item->gross_total, 2),
                    'total_discount' => number_format($item->total_discount, 2),
                    'net_total' => number_format($item->net_total, 2),
                    'total_returns' => number_format($totalReturns, 2),
                    'net_total_after_returns' => number_format($netTotalAfterReturns, 2),
                    'total_balance' => number_format($item->total_balance, 2),
                ];
            });

        $totalSalesCount = $applyPriceTypeFilter(Sale::query())
            ->whereBetween('sale_date', [$startDate, $endDate])
            ->count();

        $salesDetails = $applyPriceTypeFilter(Sale::with([
                'customer:id,name',
                'user:id,name',
                'products:id,sale_id,product_id,quantity,price,original_price,product_discount_amount,total,discount_amount,net_amount,is_return',
                'products.product:id,name,purchase_price',
            ]))
            ->whereBetween('sale_date', [$startDate, $endDate])
            ->orderByDesc('sale_date')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(function ($sale) {
                $activeProducts = $sale->products->where('is_return', false);
                $itemsSold = (float) $activeProducts->sum('quantity');
                $cost = (float) $activeProducts->sum(function ($item) {
                    return (float) $item->quantity * (float) ($item->product->purchase_price ?? 0);
                });
                $revenue = (float) $activeProducts->sum('net_amount');
                $returnedAmount = (float) $sale->products
                    ->where('is_return', true)
                    ->sum('net_amount');

                return [
                    'id' => $sale->id,
                    'invoice_no' => $sale->invoice_no,
                    'sale_date' => optional($sale->sale_date)->format('Y-m-d'),
                    'customer' => $sale->customer?->name ?: 'Walk-in Customer',
                    'cashier' => $sale->user?->name,
                    'sale_type' => $sale->type == 2 ? 'Wholesale' : 'Retail',
                    'price_type' => ucfirst($sale->price_type ?: ($sale->type == 2 ? 'wholesale' : 'retail')) . ' Price',
                    'items_sold' => number_format($itemsSold, 2),
                    'subtotal' => number_format((float) $sale->total_amount, 2),
                    'discount' => number_format((float) $sale->discount, 2),
                    'net_amount' => number_format((float) $revenue, 2),
                    'cost' => number_format($cost, 2),
                    'profit' => number_format($revenue - $cost, 2),
                    'returned_amount' => number_format($returnedAmount, 2),
                    'payment_status' => (float) $sale->balance > 0 ? 'Credit' : 'Paid',
                    'balance' => number_format((float) $sale->balance, 2),
                ];
            });

        $activeSaleProducts = SalesProduct::where('is_return', false)
            ->whereHas('sale', function ($query) use ($startDate, $endDate, $applyPriceTypeFilter) {
                $query->whereBetween('sale_date', [$startDate, $endDate]);
                $applyPriceTypeFilter($query);
            })
            ->with('product:id,purchase_price')
            ->get();

        $salesTotal = (float) $activeSaleProducts->sum('net_amount');
        $itemsSoldTotal = (float) $activeSaleProducts->sum('quantity');
        $costTotal = (float) $activeSaleProducts->sum(function ($item) {
            return (float) $item->quantity * (float) ($item->product->purchase_price ?? 0);
        });
        $shopExpensesTotal = (float) ShopExpense::whereBetween('expense_date', [$startDate, $endDate])->sum('amount');
        $grossProfitTotal = $salesTotal - $costTotal;

        $itemWiseSales = $applyPriceTypeFilter(DB::table('sales_products')
            ->join('sales', 'sales_products.sale_id', '=', 'sales.id')
            ->join('products', 'sales_products.product_id', '=', 'products.id')
            ->where('sales_products.is_return', false)
            ->whereBetween('sales.sale_date', [$startDate, $endDate])
            ->selectRaw("products.id as product_id, COALESCE(NULLIF(products.product_search_code, ''), products.barcode, '') as product_code, products.name as product_name")
            ->selectRaw('SUM(sales_products.quantity) as sold_qty')
            ->selectRaw('SUM(sales_products.quantity * sales_products.price) as total_sales')
            ->selectRaw('SUM(sales_products.quantity * COALESCE(products.purchase_price, 0)) as total_cost'))
            ->groupBy('products.id', 'products.product_search_code', 'products.barcode', 'products.name')
            ->orderBy('products.name')
            ->get()
            ->map(function ($item) {
                $totalSales = (float) $item->total_sales;
                $totalCost = (float) $item->total_cost;
                $profit = $totalSales - $totalCost;

                return [
                    'product_id' => $item->product_id,
                    'product_code' => $item->product_code,
                    'product_name' => $item->product_name,
                    'sold_qty' => (float) $item->sold_qty,
                    'total_sales' => round($totalSales, 2),
                    'total_cost' => round($totalCost, 2),
                    'profit' => round($profit, 2),
                    'profit_margin' => $totalSales != 0.0 ? round(($profit / $totalSales) * 100, 2) : 0,
                ];
            })
            ->values();

        $itemWiseTotals = [
            'sold_qty' => (float) $itemWiseSales->sum('sold_qty'),
            'total_sales' => round((float) $itemWiseSales->sum('total_sales'), 2),
            'total_cost' => round((float) $itemWiseSales->sum('total_cost'), 2),
            'profit' => round((float) $itemWiseSales->sum('profit'), 2),
        ];
        $itemWiseTotals['profit_margin'] = $itemWiseTotals['total_sales'] != 0.0
            ? round(($itemWiseTotals['profit'] / $itemWiseTotals['total_sales']) * 100, 2)
            : 0;

        // Product Sales Report
        $productSalesReport = Product::select('id', 'name', 'barcode')
            ->with([
                'salesProducts.sale' => function($query) use ($startDate, $endDate, $applyPriceTypeFilter) {
                    $query->select('id', 'sale_date', 'price_type', 'type')
                        ->whereBetween('sale_date', [$startDate, $endDate]);
                    $applyPriceTypeFilter($query);
                },
                'salesProducts' => function($query) use ($startDate, $endDate, $applyPriceTypeFilter) {
                    $query->select('id', 'product_id', 'quantity', 'price', 'total', 'sale_id')
                        ->whereHas('sale', function($q) use ($startDate, $endDate, $applyPriceTypeFilter) {
                            $q->whereBetween('sale_date', [$startDate, $endDate]);
                            $applyPriceTypeFilter($q);
                        });
                },
                'returnProducts.salesReturn' => function($query) use ($startDate, $endDate) {
                    $query->select('id', 'return_date', 'status');
                },
                'returnProducts' => function($query) use ($startDate, $endDate, $applyPriceTypeFilter) {
                    $query->select('id', 'product_id', 'quantity', 'price', 'total', 'sales_return_id')
                        ->whereHas('salesReturn', function($q) use ($startDate, $endDate, $applyPriceTypeFilter) {
                            $q->whereBetween('return_date', [$startDate, $endDate])
                              ->where('status', 1)
                              ->whereHas('sale', function($saleQuery) use ($applyPriceTypeFilter) {
                                  $applyPriceTypeFilter($saleQuery);
                              });
                        });
                }
            ])
            ->get()
            ->map(function ($product) {
                $totalSalesQty = $product->salesProducts->sum('quantity');
                $totalSalesAmount = $product->salesProducts->sum('total');
                $totalReturnsQty = $product->returnProducts->sum('quantity');
                $totalReturnsAmount = $product->returnProducts->sum('total');
                $netSalesQty = $totalSalesQty - $totalReturnsQty;
                $netSalesAmount = $totalSalesAmount - $totalReturnsAmount;

                // Get the earliest sale date for this product in the range
                $salesDate = $product->salesProducts->sortBy(function($sp) {
                    return $sp->sale ? $sp->sale->sale_date : null;
                })->first();
                if ($salesDate && $salesDate->sale && $salesDate->sale->sale_date) {
                    $salesDateFormatted = \Carbon\Carbon::parse($salesDate->sale->sale_date)->format('Y-m-d');
                } else {
                    $salesDateFormatted = null;
                }

                $returnsDateObj = $product->returnProducts->sortBy(function($rp) {
                    return $rp->salesReturn ? $rp->salesReturn->return_date : null;
                })->first();
                if ($returnsDateObj && $returnsDateObj->salesReturn && $returnsDateObj->salesReturn->return_date) {
                    $returnsDateFormatted = \Carbon\Carbon::parse($returnsDateObj->salesReturn->return_date)->format('Y-m-d');
                } else {
                    $returnsDateFormatted = null;
                }

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'barcode' => $product->barcode,
                    'sales_date' => $salesDateFormatted,
                    'sales_quantity' => $totalSalesQty,
                    'sales_amount' => number_format($totalSalesAmount, 2),
                    'returns_date' => $returnsDateFormatted,
                    'returns_quantity' => $totalReturnsQty,
                    'returns_amount' => number_format($totalReturnsAmount, 2),
                    'net_sales_quantity' => $netSalesQty,
                    'net_sales_amount' => number_format($netSalesAmount, 2),
                ];
            })
            ->filter(function ($item) {
                return $item['sales_quantity'] > 0 || $item['returns_quantity'] > 0;
            })
            ->values();

        return Inertia::render('Reports/SalesReport', [
            'incomeSummary' => $incomeSummary,
            'salesSummary' => $salesSummary,
            'productSalesReport' => $productSalesReport,
            'itemWiseSales' => $itemWiseSales,
            'itemWiseTotals' => $itemWiseTotals,
            'salesDetails' => $salesDetails,
            'shopExpensesTotal' => number_format($shopExpensesTotal, 2),
            'netSalesAfterExpenses' => number_format($salesTotal - $shopExpensesTotal, 2),
            'itemsSoldTotal' => number_format($itemsSoldTotal, 2),
            'costTotal' => number_format($costTotal, 2),
            'profitTotal' => number_format($grossProfitTotal, 2),
            'netProfitTotal' => number_format($grossProfitTotal - $shopExpensesTotal, 2),
            'totalIncome' => number_format($totalIncome, 2),
            'totalSalesCount' => $totalSalesCount,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'priceTypeFilter' => $priceTypeFilter,
            'currencySymbol' => $currencySymbol,
        ]);
    }

    /**
     * Export the filtered sales report, including every matching invoice.
     */
    public function exportSalesReportPdf(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        $validated = $request->validate([
            'price_type' => 'nullable|in:all,purchase,wholesale,retail',
        ]);
        $priceTypeFilter = $validated['price_type'] ?? 'all';
        $currency = CompanyInformation::first()?->currency ?? 'Rs.';

        $applyPriceTypeFilter = function ($query) use ($priceTypeFilter) {
            if ($priceTypeFilter === 'purchase') {
                return $query->where('sales.price_type', 'purchase');
            }

            if ($priceTypeFilter === 'wholesale') {
                return $query->where(function ($query) {
                    $query->where('sales.price_type', 'wholesale')
                        ->orWhere(function ($query) {
                            $query->whereNull('sales.price_type')->where('sales.type', 2);
                        });
                });
            }

            if ($priceTypeFilter === 'retail') {
                return $query->where(function ($query) {
                    $query->where('sales.price_type', 'retail')
                        ->orWhere(function ($query) {
                            $query->whereNull('sales.price_type')->where('sales.type', 1);
                        });
                });
            }

            return $query;
        };

        $sales = $applyPriceTypeFilter(Sale::with([
                'customer:id,name',
                'products:id,sale_id,product_id,quantity,net_amount,is_return',
                'products.product:id,purchase_price',
            ]))
            ->whereBetween('sale_date', [$startDate, $endDate])
            ->orderByDesc('sale_date')
            ->orderByDesc('id')
            ->get()
            ->map(function ($sale) {
                $activeProducts = $sale->products->where('is_return', false);
                $itemsSold = (float) $activeProducts->sum('quantity');
                $cost = (float) $activeProducts->sum(function ($item) {
                    return (float) $item->quantity * (float) ($item->product->purchase_price ?? 0);
                });
                $revenue = (float) $activeProducts->sum('net_amount');

                return [
                    'invoice_no' => $sale->invoice_no,
                    'sale_date' => optional($sale->sale_date)->format('Y-m-d'),
                    'customer' => $sale->customer?->name ?: 'Walk-in Customer',
                    'price_type' => ucfirst($sale->price_type ?: ($sale->type == 2 ? 'wholesale' : 'retail')) . ' Price',
                    'items_sold_value' => $itemsSold,
                    'items_sold' => number_format($itemsSold, 2),
                    'subtotal' => number_format((float) $sale->total_amount, 2),
                    'discount' => number_format((float) $sale->discount, 2),
                    'sales_value' => $revenue,
                    'sales' => number_format($revenue, 2),
                    'cost_value' => $cost,
                    'cost' => number_format($cost, 2),
                    'profit' => number_format($revenue - $cost, 2),
                    'payment_status' => (float) $sale->balance > 0 ? 'Credit' : 'Paid',
                ];
            });

        $salesTotal = (float) $sales->sum('sales_value');
        $costTotal = (float) $sales->sum('cost_value');
        $shopExpensesTotal = (float) ShopExpense::whereBetween('expense_date', [$startDate, $endDate])->sum('amount');

        $pdf = Pdf::loadView('reports.Components.sales-report-pdf', [
            'sales' => $sales,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'priceTypeFilter' => $priceTypeFilter,
            'currency' => $currency,
            'itemsSoldTotal' => number_format($sales->sum('items_sold_value'), 2),
            'costTotal' => number_format($costTotal, 2),
            'profitTotal' => number_format($salesTotal - $costTotal, 2),
            'shopExpensesTotal' => number_format($shopExpensesTotal, 2),
            'netSalesAfterExpenses' => number_format($salesTotal - $shopExpensesTotal, 2),
            'netProfitTotal' => number_format($salesTotal - $costTotal - $shopExpensesTotal, 2),
        ])->setPaper('a4', 'landscape');

        return $pdf->download('sales-report-' . $startDate . '-to-' . $endDate . '.pdf');
    }

    /**
     * Display product-wise sales report
     *
     * Analyzes sales performance at product level with metrics:
     * - Total quantity sold
     * - Total revenue
     * - Average price
     * Filterable by date range and sale type.
     *
     * @param Request $request - Contains filter parameters
     * @return \Inertia\Response
     */
    public function productSalesReport(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        $currencySymbol  = CompanyInformation::first();

        $productSalesReport = Product::select('id', 'name', 'barcode')
            ->with([
                'salesProducts' => function($query) use ($startDate, $endDate) {
                    $query->select('id', 'product_id', 'quantity', 'price', 'total', 'sale_id')
                        ->whereHas('sale', function($q) use ($startDate, $endDate) {
                            $q->whereBetween('sale_date', [$startDate, $endDate]);
                        });
                },
                'returnProducts' => function($query) use ($startDate, $endDate) {
                    $query->select('id', 'product_id', 'quantity', 'price', 'total', 'sales_return_id')
                        ->whereHas('salesReturn', function($q) use ($startDate, $endDate) {
                            $q->whereBetween('return_date', [$startDate, $endDate])
                              ->where('status', 1);
                        });
                }
            ])
            ->get()
            ->map(function ($product) {
                $totalSalesQty = $product->salesProducts->sum('quantity');
                $totalSalesAmount = $product->salesProducts->sum('total');
                $totalReturnsQty = $product->returnProducts->sum('quantity');
                $totalReturnsAmount = $product->returnProducts->sum('total');
                $netSalesQty = $totalSalesQty - $totalReturnsQty;
                $netSalesAmount = $totalSalesAmount - $totalReturnsAmount;

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'barcode' => $product->barcode,
                    'sales_quantity' => $totalSalesQty,
                    'sales_amount' => number_format($totalSalesAmount, 2),
                    'returns_quantity' => $totalReturnsQty,
                    'returns_amount' => number_format($totalReturnsAmount, 2),
                    'net_sales_quantity' => $netSalesQty,
                    'net_sales_amount' => number_format($netSalesAmount, 2),
                ];
            })
            ->filter(function ($item) {
                return $item['sales_quantity'] > 0 || $item['returns_quantity'] > 0;
            })
            ->values();

        return Inertia::render('Reports/ProductSalesReport', [
            'productSalesReport' => $productSalesReport,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'currencySymbol' => $currencySymbol,
        ]);
    }

    /**
     * Product Movement Based Sales Optimization Report
     *
     * Analyzes product movement and sales data to suggest sales optimization strategies:
     * - Fast-moving vs slow-moving products
     * - Products with high stock but low sales
     * - Seasonal trends and recommendations
     * - Revenue optimization opportunities
     *
     * @param Request $request - Contains filter parameters
     * @return \Inertia\Response
     */
    public function productMovementSalesOptimizationReport(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        $currencySymbol = CompanyInformation::first();
        $currency = $currencySymbol?->currency ?? 'Rs.';

        // Get products with sales and movement data
        $products = Product::select('id', 'name', 'barcode', 'shop_quantity', 'retail_price', 'wholesale_price', 'sales_unit_id')
            ->with([
                'salesProducts' => function($query) use ($startDate, $endDate) {
                    $query->select('id', 'product_id', 'quantity', 'price', 'total', 'sale_id')
                        ->whereHas('sale', function($q) use ($startDate, $endDate) {
                            $q->whereBetween('sale_date', [$startDate, $endDate]);
                        });
                },
                'productMovements' => function($query) use ($startDate, $endDate) {
                    $query->select('id', 'product_id', 'movement_type', 'quantity', 'created_at')
                        ->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
                },
                // Select id, name, and symbol for the sales unit (if symbol exists)
                'salesUnit:id,name,symbol'
            ])
            ->get()
            ->map(function ($product) use ($startDate, $endDate) {
                $totalSalesQty = $product->salesProducts->sum('quantity');
                $totalSalesAmount = $product->salesProducts->sum('total');
                $totalStock = $product->shop_quantity ;

                $daysDiff = max(1, \Carbon\Carbon::parse($startDate)->diffInDays(\Carbon\Carbon::parse($endDate)));
                $salesVelocity = $totalSalesQty / $daysDiff;
                $classification = 'Unknown';
                if ($salesVelocity >= 5) {
                    $classification = 'Fast Moving';
                } elseif ($salesVelocity >= 1) {
                    $classification = 'Medium Moving';
                } elseif ($salesVelocity > 0) {
                    $classification = 'Slow Moving';
                } else {
                    $classification = 'No Sales';
                }

                // Optimization recommendation (optional, can be customized)
                $recommendation = '';
                if ($classification === 'No Sales' && $totalStock > 0) {
                    $recommendation = 'No Sales - Review pricing or consider discontinuing';
                } elseif ($classification === 'Fast Moving') {
                    $recommendation = 'Fast Moving - Increase stock levels if needed';
                } else {
                    $recommendation = 'Optimal performance';
                }

                $salesUnitSymbol = $product->salesUnit && isset($product->salesUnit->symbol) && $product->salesUnit->symbol
                    ? $product->salesUnit->symbol
                    : ($product->salesUnit ? $product->salesUnit->name : '');

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'barcode' => $product->barcode,
                    'current_stock' => $totalStock,
                    'sales_quantity' => $totalSalesQty,
                    'sales_amount' => round((float) $totalSalesAmount, 2),
                    'classification' => $classification,
                    'recommendation' => $recommendation,
                    'sales_unit_symbol' => $salesUnitSymbol,
                ];
            })
            ->sortByDesc('sales_velocity')
            ->values();

        // Summary statistics (only Fast Moving and No Sales)
        $summary = [
            'total_products' => $products->count(),
            'fast_moving' => $products->where('classification', 'Fast Moving')->count(),
            'no_sales' => $products->where('classification', 'No Sales')->count(),
            'total_revenue' => round($products->sum(function($p) { return (float) $p['sales_amount']; }), 2),
        ];

        return Inertia::render('Reports/ProductMovementSalesOptimization', [
            'products' => $products,
            'summary' => $summary,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'currencySymbol' => $currencySymbol,
            'currency' => $currency,
        ]);
    }

    /**
     * Export Product Movement Sales Optimization report as PDF
     *
     * @param Request $request
     * @return \Illuminate\Http\Response
     */
    public function exportProductMovementSalesOptimizationPdf(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        $classificationFilter = $request->input('classification', null);

        // Rebuild the products collection (same logic as the page)
        $products = Product::select('id', 'name', 'barcode', 'shop_quantity', 'retail_price', 'wholesale_price')
            ->with([
                'salesProducts' => function($query) use ($startDate, $endDate) {
                    $query->select('id', 'product_id', 'quantity', 'price', 'total', 'sale_id')
                        ->whereHas('sale', function($q) use ($startDate, $endDate) {
                            $q->whereBetween('sale_date', [$startDate, $endDate]);
                        });
                },
                'productMovements' => function($query) use ($startDate, $endDate) {
                    $query->select('id', 'product_id', 'movement_type', 'quantity', 'created_at')
                        ->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
                }
            ])
            ->get()
            ->map(function ($product) {
                $totalSalesQty = $product->salesProducts->sum('quantity');
                $totalSalesAmount = $product->salesProducts->sum('total');
                $totalStock = $product->shop_quantity;

                $daysDiff = max(1, Carbon::parse(request()->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d')))
                    ->diffInDays(Carbon::parse(request()->input('end_date', Carbon::now()->format('Y-m-d')))));
                $salesVelocity = $totalSalesQty / $daysDiff;
                $stockTurnoverDays = $salesVelocity > 0 ? $totalStock / $salesVelocity : 999;
                $revenuePerUnit = $totalSalesQty > 0 ? $totalSalesAmount / $totalSalesQty : 0;

                $classification = 'Unknown';
                if ($salesVelocity >= 5) {
                    $classification = 'Fast Moving';
                } elseif ($salesVelocity >= 1) {
                    $classification = 'Medium Moving';
                } elseif ($salesVelocity > 0) {
                    $classification = 'Slow Moving';
                } else {
                    $classification = 'No Sales';
                }

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'barcode' => $product->barcode,
                    'current_stock' => $totalStock,
                    'sales_quantity' => $totalSalesQty,
                    'sales_amount' => round((float) $totalSalesAmount, 2),
                    'sales_velocity' => round((float) $salesVelocity, 2),
                    'stock_turnover_days' => round((float) $stockTurnoverDays, 1),
                    'revenue_per_unit' => round((float) $revenuePerUnit, 2),
                    'retail_price' => round((float) $product->retail_price, 2),
                    'classification' => $classification,
                ];
            })
            ->sortByDesc('sales_velocity')
            ->values();

        if ($classificationFilter) {
            $products = $products->filter(function ($p) use ($classificationFilter) {
                return $p['classification'] === $classificationFilter;
            })->values();
        }

        $currencySymbol = CompanyInformation::first();
        $currency = $currencySymbol?->currency ?? 'Rs.';

        // Generate PDF using DomPDF if available
        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.Components.product-movement-sales-optimization-pdf', [
                'products' => $products,
                'startDate' => $startDate,
                'endDate' => $endDate,
                'currency' => $currency,
                'classification' => $classificationFilter,
            ]);
            return $pdf->download('product-movement-sales-optimization-' . date('Y-m-d') . '.pdf');
        }

        return back()->with('error', 'PDF export not available. Install barryvdh/laravel-dompdf package.');
    }

    /**
     * Export Product Movement Sales Optimization report as CSV
     *
     * @param Request $request
     * @return \Illuminate\Http\Response
     */
    public function exportProductMovementSalesOptimizationCsv(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        $classificationFilter = $request->input('classification', null);

        // Rebuild products same as page
        $products = Product::select('id', 'name', 'barcode', 'shop_quantity', 'retail_price', 'wholesale_price')
            ->with([
                'salesProducts' => function($query) use ($startDate, $endDate) {
                    $query->select('id', 'product_id', 'quantity', 'price', 'total', 'sale_id')
                        ->whereHas('sale', function($q) use ($startDate, $endDate) {
                            $q->whereBetween('sale_date', [$startDate, $endDate]);
                        });
                }
            ])
            ->get()
            ->map(function ($product) {
                $totalSalesQty = $product->salesProducts->sum('quantity');
                $totalSalesAmount = $product->salesProducts->sum('total');
                $totalStock = $product->shop_quantity;

                $daysDiff = max(1, Carbon::parse(request()->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d')))
                    ->diffInDays(Carbon::parse(request()->input('end_date', Carbon::now()->format('Y-m-d')))));
                $salesVelocity = $totalSalesQty / $daysDiff;

                $classification = 'Unknown';
                if ($salesVelocity >= 5) {
                    $classification = 'Fast Moving';
                } elseif ($salesVelocity >= 1) {
                    $classification = 'Medium Moving';
                } elseif ($salesVelocity > 0) {
                    $classification = 'Slow Moving';
                } else {
                    $classification = 'No Sales';
                }

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'barcode' => $product->barcode,
                    'current_stock' => $totalStock,
                    'sales_quantity' => $totalSalesQty,
                    'sales_amount' => round((float) $totalSalesAmount, 2),
                    'classification' => $classification,
                ];
            })
            ->sortByDesc('sales_velocity')
            ->values();

        if ($classificationFilter) {
            $products = $products->filter(function ($p) use ($classificationFilter) {
                return $p['classification'] === $classificationFilter;
            })->values();
        }

        $filename = 'product-movement-sales-optimization-' . date('Y-m-d') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $columns = ['ID','Product','Barcode','Current Stock','Sales Quantity','Sales Amount','Classification'];

        $callback = function() use ($products, $columns) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);
            foreach ($products as $p) {
                fputcsv($file, [
                    $p['id'],
                    $p['name'],
                    $p['barcode'],
                    $p['current_stock'],
                    $p['sales_quantity'],
                    $p['sales_amount'],
                    $p['classification'],
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Display current stock levels report
     *
     * Shows inventory status for all products including:
     * - Current quantity on hand
     * - Retail and wholesale prices
     * - Stock valuation
     *
     * @return \Inertia\Response
     */
    public function stockReport(Request $request)
    {
        $filters = $this->validatedStockReportFilters($request);
        $query = $this->stockReportQuery($filters);
        $productsStock = (clone $query)
            ->orderBy('products.name')
            ->paginate(15)
            ->withQueryString();
        $productsStock->getCollection()->transform(
            fn ($product) => $this->formatStockReportProduct($product)
        );

        $summary = $this->stockReportQuery($filters, true)->first();
        $totalSales = (float) $summary->total_item_sales;
        $totalProfit = (float) $summary->total_net_profit;

        return Inertia::render('Reports/StockReport', [
            'productsStock' => $productsStock,
            'totals' => [
                'stock_quantity' => (float) $summary->stock_quantity,
                'stock_valuation' => (float) $summary->stock_valuation,
                'expected_retail_value' => (float) $summary->expected_retail_value,
                'total_sold_quantity' => (float) $summary->total_sold_quantity,
                'total_item_sales' => $totalSales,
                'total_cogs' => (float) $summary->total_cogs,
                'total_net_profit' => $totalProfit,
                'profit_margin' => $totalSales > 0 ? ($totalProfit / $totalSales) * 100 : 0,
            ],
            'categories' => Category::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn ($category) => ['id' => $category->id, 'name' => $category->name])
                ->values(),
            'brands' => Brand::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn ($brand) => ['id' => $brand->id, 'name' => $brand->name])
                ->values(),
            'filters' => $filters,
            'currency' => 'LKR',
        ]);
    }

    private function validatedStockReportFilters(Request $request): array
    {
        return $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'stock_status' => ['nullable', 'in:in_stock,low_stock,out_of_stock'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
    }

    private function stockReportQuery(array $filters, bool $summary = false)
    {
        // Sales has no completion-status column; posted invoice lines exclude lines marked as returns.
        $sales = DB::table('sales_products as stock_sales_items')
            ->join('sales as stock_sales', 'stock_sales.id', '=', 'stock_sales_items.sale_id')
            ->where('stock_sales_items.is_return', false)
            ->when($filters['start_date'] ?? null, function ($query, $startDate) {
                $query->where('stock_sales.sale_date', '>=', $startDate);
            })
            ->when($filters['end_date'] ?? null, function ($query, $endDate) {
                $query->where('stock_sales.sale_date', '<=', $endDate);
            })
            ->select('stock_sales_items.product_id')
            ->selectRaw('SUM(stock_sales_items.quantity) AS total_sold_quantity')
            ->selectRaw('SUM(stock_sales_items.net_amount) AS total_item_sales_revenue')
            ->groupBy('stock_sales_items.product_id');

        $query = Product::query()
            ->leftJoinSub($sales, 'stock_sales_summary', function ($join) {
                $join->on('stock_sales_summary.product_id', '=', 'products.id');
            })
            ->leftJoin('categories as stock_categories', 'stock_categories.id', '=', 'products.category_id')
            ->leftJoin('brands as stock_brands', 'stock_brands.id', '=', 'products.brand_id')
            ->leftJoin('discounts as stock_discounts', 'stock_discounts.id', '=', 'products.discount_id')
            ->when($filters['category_id'] ?? null, function ($builder, $categoryId) {
                $builder->where('products.category_id', $categoryId);
            })
            ->when($filters['brand_id'] ?? null, function ($builder, $brandId) {
                $builder->where('products.brand_id', $brandId);
            })
            ->when($filters['search'] ?? null, function ($builder, $search) {
                $builder->where(function ($searchQuery) use ($search) {
                    $searchQuery->where('products.name', 'like', '%' . $search . '%')
                        ->orWhere('products.barcode', 'like', '%' . $search . '%')
                        ->orWhere('products.product_search_code', 'like', '%' . $search . '%');
                });
            })
            ->when(($filters['stock_status'] ?? null) === 'in_stock', function ($builder) {
                $builder->whereColumn('products.shop_quantity', '>', 'products.shop_low_stock_margin');
            })
            ->when(($filters['stock_status'] ?? null) === 'low_stock', function ($builder) {
                $builder->where('products.shop_quantity', '>', 0)
                    ->whereColumn('products.shop_quantity', '<=', 'products.shop_low_stock_margin');
            })
            ->when(($filters['stock_status'] ?? null) === 'out_of_stock', function ($builder) {
                $builder->where('products.shop_quantity', '<=', 0);
            });

        if ($summary) {
            return $query->selectRaw('COALESCE(SUM(products.shop_quantity), 0) AS stock_quantity')
                ->selectRaw('COALESCE(SUM(products.shop_quantity * COALESCE(products.purchase_price, 0)), 0) AS stock_valuation')
                ->selectRaw('COALESCE(SUM(products.shop_quantity * COALESCE(products.retail_price, 0)), 0) AS expected_retail_value')
                ->selectRaw('COALESCE(SUM(COALESCE(stock_sales_summary.total_sold_quantity, 0)), 0) AS total_sold_quantity')
                ->selectRaw('COALESCE(SUM(COALESCE(stock_sales_summary.total_item_sales_revenue, 0)), 0) AS total_item_sales')
                ->selectRaw('COALESCE(SUM(COALESCE(stock_sales_summary.total_sold_quantity, 0) * COALESCE(products.purchase_price, 0)), 0) AS total_cogs')
                ->selectRaw('COALESCE(SUM(COALESCE(stock_sales_summary.total_item_sales_revenue, 0) - (COALESCE(stock_sales_summary.total_sold_quantity, 0) * COALESCE(products.purchase_price, 0))), 0) AS total_net_profit');
        }

        return $query->select('products.*')
            ->addSelect('stock_categories.name as category_name')
            ->addSelect('stock_brands.name as brand_name')
            ->addSelect('stock_discounts.type as discount_type')
            ->addSelect('stock_discounts.value as discount_value')
            ->selectRaw('COALESCE(stock_sales_summary.total_sold_quantity, 0) AS total_sold_quantity')
            ->selectRaw('COALESCE(stock_sales_summary.total_item_sales_revenue, 0) AS total_item_sales_revenue')
            ->selectRaw('(products.shop_quantity * COALESCE(products.purchase_price, 0)) AS total_product_cost')
            ->selectRaw('(products.shop_quantity * COALESCE(products.retail_price, 0)) AS total_expected_retail_value')
            ->selectRaw('(COALESCE(stock_sales_summary.total_sold_quantity, 0) * COALESCE(products.purchase_price, 0)) AS total_cogs')
            ->selectRaw('(COALESCE(stock_sales_summary.total_item_sales_revenue, 0) - (COALESCE(stock_sales_summary.total_sold_quantity, 0) * COALESCE(products.purchase_price, 0))) AS total_profit');
    }

    private function formatStockReportProduct($product): array
    {
        $discountValue = $product->discount_value;
        $discountDisplay = $discountValue === null
            ? 'None'
            : ((int) $product->discount_type === 0
                ? number_format((float) $discountValue, 2) . '%'
                : 'LKR ' . number_format((float) $discountValue, 2));
        $quantity = (float) $product->shop_quantity;
        $lowStockMargin = (float) $product->shop_low_stock_margin;

        if ($quantity <= 0) {
            $stockStatus = 'Out of Stock';
        } elseif ($quantity <= $lowStockMargin) {
            $stockStatus = 'Low Stock';
        } else {
            $stockStatus = 'In Stock';
        }

        return [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->product_search_code ?: ($product->barcode ?: '—'),
            'category_name' => $product->category_name ?: '—',
            'brand_name' => $product->brand_name ?: '—',
            'shop_quantity' => $quantity,
            'purchase_price' => (float) ($product->purchase_price ?? 0),
            'retail_price' => (float) ($product->retail_price ?? 0),
            'wholesale_price' => (float) ($product->wholesale_price ?? 0),
            'discount_display' => $discountDisplay,
            'total_product_cost' => (float) $product->total_product_cost,
            'total_expected_retail_value' => (float) $product->total_expected_retail_value,
            'total_sold_quantity' => (float) $product->total_sold_quantity,
            'total_item_sales_revenue' => (float) $product->total_item_sales_revenue,
            'total_cogs' => (float) $product->total_cogs,
            'total_profit' => (float) $product->total_profit,
            'stock_status' => $stockStatus,
        ];
    }

    /**
     * Display expenses report
     *
     * Lists all expenses with category breakdown for the specified
     * date range. Includes total expenses calculation.
     *
     * @param Request $request - Contains start_date and end_date parameters
     * @return \Inertia\Response
     */
    public function expensesReport(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        $supplierId = $request->input('supplier_id');

        $expensesSummary = Expense::select(
                'payment_type',
                DB::raw('SUM(amount) as total_amount'),
                DB::raw('COUNT(*) as transaction_count')
            )
            ->whereBetween('expense_date', [$startDate, $endDate])
            ->when($supplierId, function($query) use ($supplierId) {
                $query->where('supplier_id', $supplierId);
            })
            ->groupBy('payment_type')
            ->get()
            ->map(function ($item) {
                $paymentTypes = [0 => 'Cash', 1 => 'Card', 2 => 'Cheque'];
                return [
                    'payment_type' => $item->payment_type,
                    'payment_type_name' => $paymentTypes[$item->payment_type] ?? 'Unknown',
                    'total_amount' => number_format($item->total_amount, 2),
                    'transaction_count' => $item->transaction_count,
                ];
            });

        $totalExpenses = Expense::whereBetween('expense_date', [$startDate, $endDate])
            ->when($supplierId, function($query) use ($supplierId) {
                $query->where('supplier_id', $supplierId);
            })
            ->sum('amount');

        $expensesList = Expense::with(['user:id,name', 'supplier:id,name'])
            ->select('id', 'title', 'amount', 'remark', 'expense_date', 'payment_type', 'user_id', 'supplier_id', 'reference')
            ->whereBetween('expense_date', [$startDate, $endDate])
            ->when($supplierId, function($query) use ($supplierId) {
                $query->where('supplier_id', $supplierId);
            })
            ->orderBy('expense_date', 'desc')
            ->paginate(10)
            ->withQueryString();

        // Transform the paginated collection
        $expensesList->getCollection()->transform(function ($item) {
            $paymentTypes = [0 => 'Cash', 1 => 'Card', 2 => 'Cheque'];
            return [
                'id' => $item->id,
                'title' => $item->title,
                'remark' => $item->remark,
                'amount' => number_format($item->amount, 2),
                'expense_date' => $item->expense_date,
                'payment_type' => $item->payment_type,
                'payment_type_name' => $paymentTypes[$item->payment_type] ?? 'Unknown',
                'reference' => $item->reference,
                'user_name' => $item->user->name ?? 'N/A',
                'supplier_name' => $item->supplier->name ?? 'N/A',
            ];
        });

        // Get all suppliers for the dropdown
        $suppliers = Supplier::select('id', 'name')
            ->orderBy('name')
            ->get();

        $currencySymbol = CompanyInformation::first();

        return Inertia::render('Reports/ExpensesReport', [
            'expensesSummary' => $expensesSummary,
            'expensesList' => $expensesList,
            'totalExpenses' => number_format($totalExpenses, 2),
            'startDate' => $startDate,
            'endDate' => $endDate,
            'suppliers' => $suppliers,
            'currencySymbol' => $currencySymbol,
        ]);
    }

    /**
     * Backwards-compatible alias for `expensesReport`.
     * Some routes or callers use the singular `expenseReport` name;
     * delegate to the plural implementation to avoid undefined method errors.
     */
    public function expenseReport(Request $request)
    {
        return $this->expensesReport($request);
    }

    /**
     * Display income report
     *
     * Shows all income transactions with breakdown by payment type:
     * - Cash payments
     * - Card payments
     * - Credit transactions
     *
     * @param Request $request - Contains start_date and end_date parameters
     * @return \Inertia\Response
     */
    public function incomeReport(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));

        // Calculate income summary by payment type, subtracting cash_return amounts
        $incomeSummary = Income::select(
                'payment_type',
                DB::raw("SUM(CASE WHEN transaction_type = 'cash_return' THEN -amount ELSE amount END) as total_amount"),
                DB::raw('COUNT(*) as transaction_count')
            )
            ->whereBetween('income_date', [$startDate, $endDate])
            ->groupBy('payment_type')
            ->get()
            ->map(function ($item) {
                $paymentTypes = ['Cash', 'Card', 'Credit'];
                return [
                    'payment_type' => $item->payment_type,
                    'payment_type_name' => $paymentTypes[$item->payment_type] ?? 'Unknown',
                    'total_amount' => number_format($item->total_amount, 2),
                    'transaction_count' => $item->transaction_count,
                ];
            });

        // Calculate total income, subtracting cash_return amounts
        $totalIncome = Income::whereBetween('income_date', [$startDate, $endDate])
            ->selectRaw("SUM(CASE WHEN transaction_type = 'cash_return' THEN -amount ELSE amount END) as total")
            ->value('total') ?? 0;

        // Build detailed income list for the view
        $incomeList = Income::whereBetween('income_date', [$startDate, $endDate])
            ->orderBy('income_date', 'desc')
            ->get()
            ->map(function ($item) {
                $paymentTypes = ['Cash', 'Card', 'Credit'];
                return [
                    'id' => $item->id,
                    'sale_id' => $item->sale_id,
                    'source' => $item->source,
                    'income_date' => $item->income_date,
                    'payment_type' => $item->payment_type,
                    'payment_type_name' => $paymentTypes[$item->payment_type] ?? 'Unknown',
                    'transaction_type' => $item->transaction_type ?? 'N/A',
                    'amount' => number_format($item->amount, 2),
                    'remark' => $item->remark,
                ];
            });

        $currencySymbol = CompanyInformation::first();
        $currency = $currencySymbol?->currency ?? 'Rs.';

        return Inertia::render('Reports/IncomeReport', [
            'incomeSummary' => $incomeSummary,
            'incomeList' => $incomeList,
            'totalIncome' => number_format($totalIncome, 2),
            'startDate' => $startDate,
            'endDate' => $endDate,
            'currencySymbol' => $currencySymbol,
            'currency' => $currency,
        ]);
    }

    /**
     * Display Order History Report
     *
     * Shows all sales income and return transactions from the income table
     * with invoice numbers, amounts (colored by type), payment types, etc.
     *
     * @param Request $request
     * @return \Inertia\Response
     */
    public function salesIncomeReport(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));

        $paymentTypes = ['Cash', 'Card', 'Credit'];

        // Fetch paginated income records with sale and discount information
        $salesIncomeList = Income::with('sale.products')
            ->whereBetween('income_date', [$startDate, $endDate])
            ->orderBy('income_date', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(10)
            ->withQueryString();

        // Transform the paginated collection
        $salesIncomeList->getCollection()->transform(function ($item) use ($paymentTypes) {
            $isReturn = in_array($item->transaction_type, ['product_return', 'cash_return']);
            $type = $isReturn ? 'Return' : 'Income';

            return [
                'id' => $item->id,
                'invoice_no' => $item->sale?->invoice_no ?? 'N/A',
                'income_date' => $item->income_date,
                'amount' => number_format($item->amount ?? 0, 2),
                'discount' => number_format($this->getSalesIncomeDiscount($item, $isReturn), 2),
                'type' => $type,
                'is_return' => $isReturn,
                'payment_type' => $item->payment_type,
                'payment_type_name' => $paymentTypes[$item->payment_type] ?? 'Unknown',
                'transaction_type' => $item->transaction_type ?? 'sale',
            ];
        });

        // Calculate totals from all records (not just paginated)
        $totalIncome = Income::whereBetween('income_date', [$startDate, $endDate])
            ->whereNotIn('transaction_type', ['product_return', 'cash_return'])
            ->sum('amount');

        $totalReturns = Income::whereBetween('income_date', [$startDate, $endDate])
            ->whereIn('transaction_type', ['product_return', 'cash_return'])
            ->sum('amount');

        $netIncome = $totalIncome - $totalReturns;

        $currencySymbol = CompanyInformation::first();
        $currency = $currencySymbol?->currency ?? 'Rs.';

        return Inertia::render('Reports/SalesIncomeReport', [
            'salesIncomeList' => $salesIncomeList,
            'totalIncome' => number_format($totalIncome, 2),
            'totalReturns' => number_format($totalReturns, 2),
            'netIncome' => number_format($netIncome, 2),
            'startDate' => $startDate,
            'endDate' => $endDate,
            'currencySymbol' => $currencySymbol,
            'currency' => $currency,
        ]);
    }

    private function getSalesIncomeDiscount($income, $isReturn)
    {
        if ($isReturn || !$income->sale) {
            return 0;
        }

        $productDiscount = $income->sale->products
            ->where('is_return', false)
            ->sum('product_discount_amount');

        return (float) $income->sale->discount + (float) $productDiscount;
    }

    /**
     * Display Goods Received Note (GRN) report
     *
     * Shows all GRN records with:
     * - Supplier information
     * - Product details and quantities
     * - Pricing and totals (subtotal, discount, tax)
     * Filterable by date range (single day or range).
     *
     * @param Request $request - Contains start_date and end_date parameters
     * @return \Inertia\Response
     */
    public function grnReport(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        $data = $this->buildGoodsReceivedNoteData($startDate, $endDate);
        $currencySymbol = CompanyInformation::first();
        $currency = CompanyInformation::first()?->currency ?? 'Rs.';

        return Inertia::render('Reports/GoodReceivedNoteReport', [
            'grnRows' => $data['rows'],
            'grnTotals' => $data['totals'],
            'startDate' => $startDate,
            'endDate' => $endDate,
            'currencySymbol' => $currencySymbol,
            'currency' => $currency,
        ]);
    }

    /**
     * Display GRN Return report
     *
     * Shows all goods returned to suppliers with:
     * - Return reference and date
     * - Product breakdown with quantities
     * - Estimated return value
     * Filterable by date range.
     *
     * @param Request $request - Contains start_date and end_date parameters
     * @return \Inertia\Response
     */
    public function grnReturnReport(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        $data = $this->buildGrnReturnData($startDate, $endDate);
        $currencySymbol = CompanyInformation::first();
        $currency = $currencySymbol?->currency ?? 'Rs.';

        return Inertia::render('Reports/GoodsReceivedNoteReturnReport', [
            'returnRows' => $data['rows'],
            'returnTotals' => $data['totals'],
            'startDate' => $startDate,
            'endDate' => $endDate,
            'currencySymbol' => $currencySymbol,
            'currency' => $currency,
        ]);
    }

    /**
     * Export Goods Received Note Report as PDF
     *
     * Generates a formatted PDF document of all Goods Received Note records
     * including product details, pricing, and summary totals.
     * Uses the view: reports.Components.good-receive-note-pdf.blade.php
     *
     * @param Request $request - Contains start_date and end_date parameters
     * @return \Illuminate\Http\Response PDF download or error redirect
     */
    public function exportGoodReceiveNotePdf(Request $request)
    {
        try {
            // Extract date range parameters
            $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
            $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
            $data = $this->buildGoodsReceivedNoteData($startDate, $endDate);
            $currency = CompanyInformation::first()?->currency ?? 'Rs.';
            if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
                $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.Components.good-receive-note-pdf', [
                    'rows' => $data['rows'],
                    'totals' => $data['totals'],
                    'startDate' => $startDate,
                    'endDate' => $endDate,
                    'currency' => $currency,
                ]);
                return $pdf->download('goods-received-note-report-' . date('Y-m-d') . '.pdf');
            }

            return back()->with('error', 'PDF export not available. Install barryvdh/laravel-dompdf package.');
        } catch (\Exception $e) {
            \Log::error('GRN PDF Export Error: ' . $e->getMessage());
            return back()->with('error', 'Failed to generate PDF: ' . $e->getMessage());
        }
    }

    /**
     * Export Goods Received Note Report as Excel/CSV
     *
     * Streams a CSV file with GRN details:
     * Date, GRN No, Supplier, Total Quantity, Subtotal, Discount, Tax, Grand Total
     *
     * @param Request $request - Contains start_date and end_date parameters
     * @return \Illuminate\Http\Response CSV stream download
     */
    public function exportGoodReceiveNoteExcel(Request $request)
    {
        // Extract date range parameters
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        $data = $this->buildGoodsReceivedNoteData($startDate, $endDate);
        $currency = CompanyInformation::first()?->currency ?? 'Rs.';

        $filename = 'goods-received-note-report-' . date('Y-m-d') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $columns = ['GRN No','Supplier','Date','Products','Gross','Discount','Tax','Net','Status'];

        $callback = function() use ($data, $columns, $currency) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);
            foreach ($data['rows'] as $row) {
                $products = collect($row['items'] ?? [])->map(function ($item) {
                    return ($item['name'] ?? 'N/A') . ' - ' . ($item['quantity'] ?? 0);
                })->implode("\n");

                fputcsv($file, [
                    $row['grn_no'],
                    $row['supplier_name'],
                    $row['date'],
                    $products,
                    $currency . ' ' . $row['gross_total'],
                    $currency . ' ' . ($row['line_discount'] + $row['header_discount']),
                    $currency . ' ' . $row['tax_total'],
                    $currency . ' ' . $row['net_total'],
                    $row['status'],
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Export GRN Return report as PDF
     *
     * Generates a formatted PDF of goods returned to suppliers
     * with item details and estimated value calculations.
     * Uses the view: reports.Components.grn-return-pdf.blade.php
     *
     * @param Request $request - Contains start_date and end_date parameters
     * @return \Illuminate\Http\Response PDF download or error redirect
     */
    public function exportGoodReceiveNoteReturnPdf(Request $request)
    {
        try {
            // Extract date range parameters
            $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
            $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
            $data = $this->buildGrnReturnData($startDate, $endDate);
            $currency = CompanyInformation::first()?->currency ?? 'Rs.';

            if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
                $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.Components.good-receive-note-return-pdf', [
                    'rows' => $data['rows'],
                    'totals' => $data['totals'],
                    'startDate' => $startDate,
                    'endDate' => $endDate,
                    'currency' => $currency,
                ]);
                return $pdf->download('goods-received-note-return-report-' . date('Y-m-d') . '.pdf');
            }

            return back()->with('error', 'PDF export not available. Install barryvdh/laravel-dompdf package.');
        } catch (\Exception $e) {
            \Log::error('GRN Return PDF Export Error: ' . $e->getMessage());
            return back()->with('error', 'Failed to generate PDF: ' . $e->getMessage());
        }
    }

    /**
     * Export GRN Return report as Excel/CSV
     *
     * Streams a CSV file with return details:
     * Date, GRN No, Handled By, Total Quantity, Estimated Value
     *
     * @param Request $request - Contains start_date and end_date parameters
     * @return \Illuminate\Http\Response CSV stream download
     */
    public function exportGoodReceiveNoteReturnExcel(Request $request)
    {
        // Extract date range parameters
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        $data = $this->buildGrnReturnData($startDate, $endDate);
        $currency = CompanyInformation::first()?->currency ?? 'Rs.';

        $filename = 'goods-received-notes-return-report-' . date('Y-m-d') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $columns = ['Date','GRN No','Handled By','Qty','Estimated Value','Items'];

        $callback = function() use ($data, $columns, $currency) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);
            foreach ($data['rows'] as $row) {
                $items = collect($row['items'] ?? [])->map(function ($item) {
                    return ($item['product_name'] ?? 'N/A') . ' - ' . ($item['quantity'] ?? 0) . ' pcs';
                })->implode("\n");

                fputcsv($file, [
                    $row['date'],
                    $row['grn_no'],
                    $row['handled_by'],
                    $row['total_quantity'],
                    $currency . ' ' . $row['estimated_value'],
                    $items,
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Export Product Movement report as PDF
     *
     * Generates a detailed PDF of inventory movements showing:
     * - Movement type (purchase, sale, transfer, return)
     * - Product details and quantities
     * - Summary by movement type
     * - Inbound/Outbound totals
     * Uses the view: reports.Components.product-movement-pdf.blade.php
     *
     * @param Request $request - Contains start_date, end_date, and optional product_id
     * @return \Illuminate\Http\Response PDF download or error redirect
     */
    public function exportProductMovementPdf(Request $request)
    {
        try {
            // Extract filter parameters
            $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
            $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
            $productId = $request->input('product_id', null);
            $data = $this->buildProductMovementData($startDate, $endDate, $productId);

            if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
                $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.Components.product-movement-pdf', [
                    'movements' => $data['movements'],
                    'summaryByType' => $data['summaryByType'],
                    'totals' => $data['totals'],
                    'startDate' => $startDate,
                    'endDate' => $endDate,
                    'productName' => $data['productName'],
                ]);
                return $pdf->download('product-movement-report-' . date('Y-m-d') . '.pdf');
            }

            return back()->with('error', 'PDF export not available. Install barryvdh/laravel-dompdf package.');
        } catch (\Exception $e) {
            \Log::error('Product Movement PDF Export Error: ' . $e->getMessage());
            return back()->with('error', 'Failed to generate PDF: ' . $e->getMessage());
        }
    }

    /**
     * Export Product Movement report as Excel/CSV
     *
     * Streams a CSV file with movement details:
     * Date, Product, Product Code, Movement Type, Quantity, Reference
     *
     * @param Request $request - Contains start_date, end_date, and optional product_id
     * @return \Illuminate\Http\Response CSV stream download
     */
    public function exportProductMovementExcel(Request $request)
    {
        // Extract filter parameters
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        $productId = $request->input('product_id', null);
        $data = $this->buildProductMovementData($startDate, $endDate, $productId);

        $filename = 'product-movement-report-' . date('Y-m-d') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $columns = ['Date','Product','Product Code','Movement Type','Quantity','Reference'];

        $callback = function() use ($data, $columns) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);
            foreach ($data['movements'] as $row) {
                fputcsv($file, [
                    $row['date_only'],
                    $row['product_name'],
                    $row['product_code'],
                    $row['movement_type'],
                    $row['quantity'],
                    $row['reference'],
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Display Product Movement report
     *
     * Tracks all inventory movements with detailed breakdown:
     * - Movement types: Purchase, Sale, Transfer, Returns
     * - Product-wise filtering
     * - Summary statistics by movement type
     * - Inbound vs Outbound analysis
     *
     * @param Request $request - Contains start_date, end_date, and optional product_id
     * @return \Inertia\Response
     */
    public function productMovementReport(Request $request)
    {
        // Extract filter parameters
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        $productId = $request->input('product_id', null);
        $movementType = $request->input('movement_type', null);

        $movementTypes = [
            ProductMovement::TYPE_PURCHASE => 'Purchase (GRN)',
            ProductMovement::TYPE_PURCHASE_RETURN => 'Purchase Return (PRN)',
            ProductMovement::TYPE_TRANSFER => 'Transfer (PTR)',
            ProductMovement::TYPE_SALE => 'Sale',
            ProductMovement::TYPE_SALE_RETURN => 'Sale Return',
            ProductMovement::TYPE_GRN_RETURN => 'GRN Return',
            ProductMovement::TYPE_STOCK_TRANSFER_RETURN => 'Stock Transfer Return',
        ];

        $query = ProductMovement::with(['product.purchaseUnit', 'product.salesUnit'])
            ->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);

        if ($productId) {
            $query->where('product_id', $productId);
        }

        if ($movementType !== null && $movementType !== '') {
            $query->where('movement_type', $movementType);
        }

        $movements = $query->orderByDesc('created_at')->paginate(10)->withQueryString();

        $movements->getCollection()->transform(function ($movement) use ($movementTypes) {
            $product = $movement->product;
            $unit = 'Units'; // Default

            // Determine unit based on movement type
            if (in_array($movement->movement_type, [ProductMovement::TYPE_PURCHASE, ProductMovement::TYPE_PURCHASE_RETURN, ProductMovement::TYPE_GRN_RETURN])) {
                $unit = $product->purchaseUnit->name ?? 'Units';
            } elseif (in_array($movement->movement_type, [ProductMovement::TYPE_SALE, ProductMovement::TYPE_SALE_RETURN])) {
                $unit = $product->salesUnit->name ?? 'Units';
            } elseif (in_array($movement->movement_type, [ProductMovement::TYPE_TRANSFER, ProductMovement::TYPE_STOCK_TRANSFER_RETURN])) {
                $unit = $product->transferUnit->name ?? 'Units';
            }

            return (object)[
                'id' => $movement->id,
                'product_name' => $product->name ?? 'N/A',
                'product_code' => $product->barcode ?? 'N/A',
                'movement_type' => $movementTypes[$movement->movement_type] ?? 'Unknown',
                'movement_type_id' => $movement->movement_type,
                'quantity' => round($movement->quantity, 2),
                'unit' => $unit,
                'reference' => $movement->reference ?? '—',
                'date' => $movement->created_at->format('Y-m-d H:i:s'),
                'date_only' => $movement->created_at->format('Y-m-d'),
            ];
        });

        // Summary by movement type (using all data, not paginated)
        $allMovements = ProductMovement::with(['product.purchaseUnit', 'product.salesUnit'])
            ->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);

        if ($productId) {
            $allMovements->where('product_id', $productId);
        }

        if ($movementType !== null && $movementType !== '') {
            $allMovements->where('movement_type', $movementType);
        }

        $allMovementsData = $allMovements->get();

        $summaryByType = [];
        foreach ($movementTypes as $typeId => $typeName) {
            $typeTotal = $allMovementsData->where('movement_type', $typeId)->sum('quantity');
            if ($typeTotal != 0) {
                $summaryByType[] = [
                    'type' => $typeName,
                    'quantity' => round($typeTotal, 2),
                    'count' => $allMovementsData->where('movement_type', $typeId)->count(),
                ];
            }
        }

        // Summary by product
        $summaryByProduct = $allMovementsData->groupBy('product_id')
            ->map(function ($items) {
                $product = $items->first()->product ?? null;
                return [
                    'product_id' => $product ? $product->id : null,
                    'product_name' => $product ? $product->name : 'N/A',
                    'product_code' => $product ? $product->barcode : 'N/A',
                    'inbound' => round(
                        $items->whereIn('movement_type', [
                            ProductMovement::TYPE_PURCHASE,
                            ProductMovement::TYPE_SALE_RETURN,
                            ProductMovement::TYPE_GRN_RETURN,
                        ])->sum('quantity'),
                        2
                    ),
                    'outbound' => round(
                        $items->whereIn('movement_type', [
                            ProductMovement::TYPE_SALE,
                            ProductMovement::TYPE_TRANSFER,
                            ProductMovement::TYPE_PURCHASE_RETURN,
                            ProductMovement::TYPE_STOCK_TRANSFER_RETURN,
                        ])->sum('quantity'),
                        2
                    ),
                    'net' => round($items->sum('quantity'), 2),
                ];
            })
            ->values();

        $totals = [
            'total_movements' => $allMovementsData->count(),
            'total_quantity_in' => round(
                $allMovementsData->whereIn('movement_type', [
                    ProductMovement::TYPE_PURCHASE,
                    ProductMovement::TYPE_SALE_RETURN,
                    ProductMovement::TYPE_GRN_RETURN,
                ])->sum('quantity'),
                2
            ),
            'total_quantity_out' => round(
                $allMovementsData->whereIn('movement_type', [
                    ProductMovement::TYPE_SALE,
                    ProductMovement::TYPE_TRANSFER,
                    ProductMovement::TYPE_PURCHASE_RETURN,
                    ProductMovement::TYPE_STOCK_TRANSFER_RETURN,
                ])->sum('quantity'),
                2
            ),
            'unique_products' => $summaryByProduct->count(),
        ];

        $products = Product::where('status', '!=', 0)->orderBy('name')->get();

        $currencySymbol = CompanyInformation::first();
        $currency = $currencySymbol?->currency ?? 'Rs.';

        return Inertia::render('Reports/ProductMovementReport', [
            'movements' => $movements,
            'summaryByType' => $summaryByType,
            'summaryByProduct' => $summaryByProduct,
            'totals' => $totals,
            'products' => $products,
            'selectedProductId' => $productId,
            'selectedMovementType' => $movementType,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'currencySymbol' => $currencySymbol,
            'currency' => $currency,
        ]);
    }
    /**
     * Products Low Stock (Store & Shop)
     */
    public function lowStockReport(Request $request)
    {
        // Simplified to show only low shop stock
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        $query = Product::select(
                'id', 'name', 'barcode', 'shop_quantity', 'shop_low_stock_margin', 'updated_at'
            );

        // Apply date filter on updated_at if provided
        if ($startDate && $endDate) {
            try {
                $s = Carbon::parse($startDate)->startOfDay();
                $e = Carbon::parse($endDate)->endOfDay();
                $query->whereBetween('updated_at', [$s, $e]);
            } catch (\Exception $ex) {
                // ignore invalid dates
            }
        }

        // Show only low stock items
        $query->whereColumn('shop_quantity', '<=', 'shop_low_stock_margin');

        $products = $query->orderBy('name')->get()->map(function ($item) {
            return [
                'id' => $item->id,
                'name' => $item->name,
                'barcode' => $item->barcode,
                'shop_quantity' => (int) $item->shop_quantity,
                'shop_low_stock_margin' => (int) $item->shop_low_stock_margin,
                'status' => $item->shop_quantity <= $item->shop_low_stock_margin ? 'Low' : 'OK',
            ];
        });

        $currencySymbol = CompanyInformation::first();

        return Inertia::render('Reports/LowStockReport', [
            'products' => $products,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'currencySymbol' => $currencySymbol,
        ]);
    }

    /**
     * Export low stock as CSV (compatible with Excel)
     */
    public function exportLowStockCsv(Request $request)
    {
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        $query = Product::select(
                'id', 'name', 'barcode', 'shop_quantity', 'shop_low_stock_margin', 'updated_at'
            );

        if ($startDate && $endDate) {
            try {
                $s = Carbon::parse($startDate)->startOfDay();
                $e = Carbon::parse($endDate)->endOfDay();
                $query->whereBetween('updated_at', [$s, $e]);
            } catch (\Exception $ex) {
                // ignore invalid dates
            }
        }

        $query->whereColumn('shop_quantity', '<=', 'shop_low_stock_margin');

        $products = $query->orderBy('name')->get();

        $filename = 'low-stock-report-' . date('Y-m-d') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $columns = ['ID','Name','Barcode','Shop Qty','Shop Margin','Shop Status'];

        $callback = function() use ($products, $columns) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);

            foreach ($products as $p) {
                $shopStatus = $p->shop_quantity <= $p->shop_low_stock_margin ? 'Low' : 'OK';
                fputcsv($file, [
                    $p->id,
                    $p->name,
                    $p->barcode,
                    $p->shop_quantity,
                    $p->shop_low_stock_margin,
                    $shopStatus,
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Export low stock as PDF using barryvdh/laravel-dompdf if available
     */
    public function exportLowStockPdf(Request $request)
    {
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        $query = Product::select(
                'id', 'name', 'barcode', 'shop_quantity', 'shop_low_stock_margin', 'updated_at'
            );

        if ($startDate && $endDate) {
            try {
                $s = Carbon::parse($startDate)->startOfDay();
                $e = Carbon::parse($endDate)->endOfDay();
                $query->whereBetween('updated_at', [$s, $e]);
            } catch (\Exception $ex) {
                // ignore invalid dates
            }
        }

        $query->whereColumn('shop_quantity', '<=', 'shop_low_stock_margin');

        $products = $query->orderBy('name')->get()->map(function ($item) {
            return [
                'id' => $item->id,
                'name' => $item->name,
                'barcode' => $item->barcode,
                'shop_quantity' => $item->shop_quantity,
                'shop_low_stock_margin' => $item->shop_low_stock_margin,
                'shop_status' => $item->shop_quantity <= $item->shop_low_stock_margin ? 'Low' : 'OK',
            ];
        });

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.Components.low-stock-pdf', ['products' => $products]);
            return $pdf->download('low-stock-report-' . date('Y-m-d') . '.pdf');
        }

        return back()->with('error', 'PDF export not available. Install barryvdh/laravel-dompdf package.');
    }

    // ==================== SHOP LOW STOCK REPORT ====================

    public function lowStockShopReport(Request $request)
    {
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        $query = Product::with(['salesUnit'])->select(
                'id', 'name', 'barcode', 'shop_quantity', 'shop_low_stock_margin', 'sales_unit_id', 'updated_at'
            );

        if ($startDate && $endDate) {
            try {
                $s = Carbon::parse($startDate)->startOfDay();
                $e = Carbon::parse($endDate)->endOfDay();
                $query->whereBetween('updated_at', [$s, $e]);
            } catch (\Exception $ex) {
                // ignore invalid dates
            }
        }

        $query->whereColumn('shop_quantity', '<=', 'shop_low_stock_margin');

        $products = $query->orderBy('name')->get()->map(function ($item) {
            return [
                'id' => $item->id,
                'name' => $item->name,
                'barcode' => $item->barcode,
                'shop_quantity' => (int) $item->shop_quantity,
                'shop_low_stock_margin' => (int) $item->shop_low_stock_margin,
                'sales_unit' => $item->salesUnit ? $item->salesUnit->name : 'N/A',
                'symbol' => $item->salesUnit ? $item->salesUnit->symbol : 'N/A',
                'status' => $item->shop_quantity <= $item->shop_low_stock_margin ? 'Low' : 'OK',
            ];
        });

        $currencySymbol = CompanyInformation::first();

        return Inertia::render('Reports/LowStockShopReport', [
            'products' => $products,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'currencySymbol' => $currencySymbol,
        ]);
    }

    public function exportLowStockShopCsv(Request $request)
    {
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        $query = Product::select(
                'id', 'name', 'barcode', 'shop_quantity', 'shop_low_stock_margin', 'updated_at'
            );

        if ($startDate && $endDate) {
            try {
                $s = Carbon::parse($startDate)->startOfDay();
                $e = Carbon::parse($endDate)->endOfDay();
                $query->whereBetween('updated_at', [$s, $e]);
            } catch (\Exception $ex) {
                // ignore invalid dates
            }
        }

        $query->whereColumn('shop_quantity', '<=', 'shop_low_stock_margin');
        $products = $query->orderBy('name')->get();

        $filename = 'low-stock-shop-report-' . date('Y-m-d') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $columns = ['ID','Name','Barcode','Shop Qty','Shop Margin','Status'];

        $callback = function() use ($products, $columns) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);

            foreach ($products as $p) {
                $status = $p->shop_quantity <= $p->shop_low_stock_margin ? 'Low' : 'OK';
                fputcsv($file, [
                    $p->id,
                    $p->name,
                    $p->barcode,
                    $p->shop_quantity,
                    $p->shop_low_stock_margin,
                    $status,
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function exportLowStockShopPdf(Request $request)
    {
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        $query = Product::with(['salesUnit'])->select(
                'id', 'name', 'barcode', 'shop_quantity', 'shop_low_stock_margin', 'sales_unit_id', 'updated_at'
            );

        if ($startDate && $endDate) {
            try {
                $s = Carbon::parse($startDate)->startOfDay();
                $e = Carbon::parse($endDate)->endOfDay();
                $query->whereBetween('updated_at', [$s, $e]);
            } catch (\Exception $ex) {
                // ignore invalid dates
            }
        }

        $query->whereColumn('shop_quantity', '<=', 'shop_low_stock_margin');
        $products = $query->orderBy('name')->get()->map(function ($item) {
            return [
                'id' => $item->id,
                'name' => $item->name,
                'barcode' => $item->barcode,
                'shop_quantity' => $item->shop_quantity,
                'shop_low_stock_margin' => $item->shop_low_stock_margin,
                'sales_unit' => $item->salesUnit ? $item->salesUnit->name : 'N/A',
                'symbol' => $item->salesUnit ? $item->salesUnit->symbol : 'N/A',
                'status' => $item->shop_quantity <= $item->shop_low_stock_margin ? 'Low' : 'OK',
            ];
        });

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.Components.low-stock-shop-pdf', [
                'products' => $products,
                'startDate' => $startDate,
                'endDate' => $endDate
            ]);
            return $pdf->download('low-stock-shop-report-' . date('Y-m-d') . '.pdf');
        }

        return back()->with('error', 'PDF export not available. Install barryvdh/laravel-dompdf package.');
    }

    /**
     * Helper: Build GRN data for export/display
     *
     * Aggregates GRN information with eager loading of relationships:
     * - Supplier details
     * - Products with quantities and pricing
     * - Calculated totals (subtotal, discount, tax, grand total)
     *
     * @param string $startDate - Start of date range (Y-m-d format)
     * @param string $endDate - End of date range (Y-m-d format)
     * @return array Contains 'rows' and 'totals' keys with aggregated data
     */
    private function buildGoodsReceivedNoteData(string $startDate, string $endDate): array
    {
        // Eager load related data to optimize query performance
        $grns = GoodsReceivedNote::with(['goods_received_note_products.product', 'supplier:id,name'])
            ->whereBetween('goods_received_note_date', [$startDate, $endDate])
            ->orderByDesc('goods_received_note_date')
            ->get();

        $rows = $grns->map(function ($grn) {
            $grossTotal = $grn->goods_received_note_products->reduce(function ($carry, $item) {
                return $carry + ((float) $item->quantity * (float) $item->purchase_price);
            }, 0);

            $lineDiscount = $grn->goods_received_note_products->sum('discount');
            $productsTotal = $grn->goods_received_note_products->sum('total');
            $headerDiscount = (float) ($grn->discount ?? 0);
            $taxTotal = (float) ($grn->tax_total ?? 0);
            $netTotal = $productsTotal - $headerDiscount + $taxTotal;

            return [
                'id' => $grn->id,
                'grn_no' => $grn->goods_received_note_no,
                'supplier_name' => $grn->supplier->name ?? 'N/A',
                'date' => $grn->goods_received_note_date,
                'items_count' => $grn->goods_received_note_products->sum('quantity'),
                'items' => $grn->goods_received_note_products->map(function ($item) {
                    return [
                        'name' => $item->product->name ?? 'N/A',
                        'quantity' => (float) $item->quantity,
                        'purchase_price' => (float) $item->purchase_price,
                        'total' => (float) $item->total,
                    ];
                })->values(),
                'gross_total' => round($grossTotal, 2),
                'line_discount' => round($lineDiscount, 2),
                'header_discount' => round($headerDiscount, 2),
                'tax_total' => round($taxTotal, 2),
                'net_total' => round($netTotal, 2),
                'status' => $grn->status,
            ];
        });

        $totals = [
            'count' => $rows->count(),
            'items_count' => $rows->sum('items_count'),
            'gross_total' => number_format($rows->sum('gross_total'), 2),
            'net_total' => number_format($rows->sum('net_total'), 2),
            'tax_total' => number_format($rows->sum('tax_total'), 2),
            'discount_total' => number_format($rows->sum('line_discount') + $rows->sum('header_discount'), 2),
        ];

        return [
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    /**
     * Helper: Build GRN Return data for export/display
     *
     * Aggregates return information with:
     * - Original GRN reference
     * - Returned products with quantities
     * - Estimated value calculations based on purchase prices
     * - User who handled the return
     *
     * @param string $startDate - Start of date range (Y-m-d format)
     * @param string $endDate - End of date range (Y-m-d format)
     * @return array Contains 'rows' and 'totals' keys with return data
     */
    private function buildGrnReturnData(string $startDate, string $endDate): array
    {
        // Eager load related data
        $returns = GoodsReceivedNoteReturn::with([
                'goodsReceivedNote:id,goods_received_note_no',
                'goodsReceivedNoteReturnProducts.product:id,name,purchase_price',
                'user:id,name',
            ])
            ->whereBetween('date', [$startDate, $endDate])
            ->orderByDesc('date')
            ->get();

        $priceLookup = GoodsReceivedNoteProduct::whereIn('goods_received_note_id', $returns->pluck('goods_received_note_id'))
            ->get()
            ->groupBy(function ($row) {
                return $row->goods_received_note_id . '-' . $row->product_id;
            });

        $rows = $returns->map(function ($return) use ($priceLookup) {
            $lineItems = [];
            $totalQty = 0;
            $estimatedValue = 0;

            foreach ($return->goodsReceivedNoteReturnProducts as $item) {
                $key = $return->goods_received_note_id . '-' . $item->product_id;
                $purchasePrice = optional(optional($priceLookup->get($key))[0])->purchase_price;

                if ($purchasePrice === null && $item->relationLoaded('product')) {
                    $purchasePrice = $item->product->purchase_price ?? 0;
                }

                $lineTotal = ((float) $item->quantity) * ((float) ($purchasePrice ?? 0));
                $totalQty += (float) $item->quantity;
                $estimatedValue += $lineTotal;

                $lineItems[] = [
                    'product_name' => $item->product->name ?? 'N/A',
                    'quantity' => (float) $item->quantity,
                    'estimated_value' => round($lineTotal, 2),
                ];
            }

            return [
                'id' => $return->id,
                'grn_no' => $return->goodsReceivedNote->goods_received_note_no ?? null,
                'date' => $return->date->format('Y-m-d'),
                'handled_by' => $return->user->name ?? 'N/A',
                'total_quantity' => round($totalQty, 2),
                'estimated_value' => round($estimatedValue, 2),
                'items' => $lineItems,
            ];
        });

        $totals = [
            'count' => $rows->count(),
            'quantity' => $rows->sum('total_quantity'),
            'estimated_value' => number_format($rows->sum('estimated_value'), 2),
        ];

        return [
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    /**
     * Helper: Build Product Movement data for export/display
     *
     * Compiles inventory movement records with:
     * - Movement type mapping (purchase, sale, transfer, returns)
     * - Product details (name, code)
     * - Summary statistics by movement type
     * - Inbound/Outbound totals for net movement calculation
     *
     * @param string $startDate - Start of date range (Y-m-d format)
     * @param string $endDate - End of date range (Y-m-d format)
     * @param int|null $productId - Optional product filter
     * @return array Contains 'movements', 'summaryByType', 'totals', and 'productName'
     */
    private function buildProductMovementData($startDate, $endDate, $productId = null)
    {
        // Map numeric movement types to readable strings
        $movementTypes = [
            ProductMovement::TYPE_PURCHASE => 'purchase',
            ProductMovement::TYPE_PURCHASE_RETURN => 'purchase_return',
            ProductMovement::TYPE_TRANSFER => 'transfer',
            ProductMovement::TYPE_SALE => 'sale',
            ProductMovement::TYPE_SALE_RETURN => 'sale_return',
            ProductMovement::TYPE_GRN_RETURN => 'grn_return',
            ProductMovement::TYPE_STOCK_TRANSFER_RETURN => 'stock_transfer_return',
        ];

        $query = ProductMovement::with('product')
            ->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);

        if ($productId) {
            $query->where('product_id', $productId);
        }

        $movements = $query->orderByDesc('created_at')->get();

        $movementRecords = $movements->map(function ($movement) use ($movementTypes) {
            return [
                'id' => $movement->id,
                'movement_date' => $movement->created_at,
                'date_only' => $movement->created_at->format('Y-m-d'),
                'product_name' => $movement->product->name ?? 'Unknown',
                'product_code' => $movement->product->barcode ?? 'N/A',
                'movement_type' => $movementTypes[$movement->movement_type] ?? 'unknown',
                'quantity' => $movement->quantity,
                'reference' => $movement->reference ?? 'N/A',
            ];
        });

        // Calculate summary by type
        $summaryByType = $movements->groupBy('movement_type')->map(function ($group, $typeId) use ($movementTypes) {
            return [
                'type_name' => $movementTypes[$typeId] ?? 'unknown',
                'count' => $group->count(),
                'total_quantity' => $group->sum('quantity'),
            ];
        });

        // Calculate totals based on type IDs
        $inboundTypes = [
            ProductMovement::TYPE_PURCHASE,
            ProductMovement::TYPE_SALE_RETURN,
            ProductMovement::TYPE_GRN_RETURN,
        ];
        $outboundTypes = [
            ProductMovement::TYPE_SALE,
            ProductMovement::TYPE_TRANSFER,
            ProductMovement::TYPE_PURCHASE_RETURN,
            ProductMovement::TYPE_STOCK_TRANSFER_RETURN,
        ];

        $totalInbound = $movements->whereIn('movement_type', $inboundTypes)->sum('quantity');
        $totalOutbound = $movements->whereIn('movement_type', $outboundTypes)->sum('quantity');

        $productName = null;
        if ($productId) {
            $product = Product::find($productId);
            $productName = $product ? $product->name : 'Unknown Product';
        }

        return [
            'movements' => $movementRecords,
            'summaryByType' => $summaryByType,
            'totals' => [
                'inbound' => $totalInbound,
                'outbound' => $totalOutbound,
                'net' => $totalInbound - $totalOutbound,
            ],
            'productName' => $productName,
        ];
    }
}
