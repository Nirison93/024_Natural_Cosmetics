<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Sales Report</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1f2937; }
        h1 { margin-bottom: 4px; font-size: 20px; }
        .header { margin-bottom: 16px; text-align: center; }
        .meta { color: #6b7280; font-size: 10px; }
        .summary { width: 100%; margin-bottom: 14px; border-collapse: collapse; }
        .summary td { width: 16.66%; padding: 8px; border: 1px solid #d1d5db; }
        .summary-label { display: block; color: #6b7280; font-size: 8px; }
        .summary-value { display: block; margin-top: 3px; font-size: 12px; font-weight: bold; }
        table.report { width: 100%; border-collapse: collapse; }
        .report th, .report td { padding: 6px 5px; border: 1px solid #d1d5db; }
        .report th { background: #e5e7eb; text-align: left; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .footer { position: fixed; right: 0; bottom: 0; left: 0; padding-top: 5px; border-top: 1px solid #d1d5db; color: #6b7280; text-align: center; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Sales Report</h1>
        <div class="meta">
            Period: {{ $startDate }} to {{ $endDate }}
            | Price type: {{ ucfirst($priceTypeFilter) }}
            | Invoices: {{ $sales->count() }}
        </div>
    </div>

    <table class="summary">
        <tr>
            <td><span class="summary-label">Total Sales After Expenses</span><span class="summary-value">{{ $currency }} {{ $netSalesAfterExpenses }}</span></td>
            <td><span class="summary-label">Total Expenses</span><span class="summary-value">{{ $currency }} {{ $shopExpensesTotal }}</span></td>
            <td><span class="summary-label">Items Sold</span><span class="summary-value">{{ $itemsSoldTotal }}</span></td>
            <td><span class="summary-label">Cost</span><span class="summary-value">{{ $currency }} {{ $costTotal }}</span></td>
            <td><span class="summary-label">Gross Profit</span><span class="summary-value">{{ $currency }} {{ $profitTotal }}</span></td>
            <td><span class="summary-label">Net Profit</span><span class="summary-value">{{ $currency }} {{ $netProfitTotal }}</span></td>
        </tr>
    </table>

    <table class="report">
        <thead>
            <tr>
                <th>Invoice</th>
                <th>Date</th>
                <th>Customer</th>
                <th>Price Type</th>
                <th class="text-right">Items</th>
                <th class="text-right">Subtotal</th>
                <th class="text-right">Discount</th>
                <th class="text-right">Sales</th>
                <th class="text-right">Cost</th>
                <th class="text-right">Profit</th>
                <th class="text-center">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($sales as $sale)
                <tr>
                    <td>{{ $sale['invoice_no'] }}</td>
                    <td>{{ $sale['sale_date'] }}</td>
                    <td>{{ $sale['customer'] }}</td>
                    <td>{{ $sale['price_type'] }}</td>
                    <td class="text-right">{{ $sale['items_sold'] }}</td>
                    <td class="text-right">{{ $currency }} {{ $sale['subtotal'] }}</td>
                    <td class="text-right">{{ $currency }} {{ $sale['discount'] }}</td>
                    <td class="text-right">{{ $currency }} {{ $sale['sales'] }}</td>
                    <td class="text-right">{{ $currency }} {{ $sale['cost'] }}</td>
                    <td class="text-right">{{ $currency }} {{ $sale['profit'] }}</td>
                    <td class="text-center">{{ $sale['payment_status'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="11" class="text-center">No sales found for this date range.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">Powered by JAAN Network (PVT) Ltd</div>
</body>
</html>
