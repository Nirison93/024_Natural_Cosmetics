<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Type;
use App\Models\MeasurementUnit;
use App\Models\CompanyInformation;
use App\Models\Discount;
use App\Models\Tax;
use App\Models\Unit;
use App\Models\ActivityLog;
use App\Models\ProductAvailableQuantity;
use App\Models\GoodsReceivedNote;
use App\Services\BatchInventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Carbon\Carbon;

class ProductController extends Controller
{
    /**
     * Generate unique barcode
     */
    private function generateBarcode()
    {
        do {
            // Generate 13 digit barcode (EAN-13 format)
            $barcode = '2' . str_pad(rand(0, 999999999999), 12, '0', STR_PAD_LEFT);
        } while (Product::where('barcode', $barcode)->exists());

        return $barcode;
    }

    /**
     * Generate a unique search code for a product based on its category's
     * category_code, e.g. "DRY-0001", "DRY-0002", "MILK-0001".
     */
    private function generateProductSearchCode($categoryId)
    {
        if (empty($categoryId)) {
            return null;
        }

        $category = Category::find($categoryId);

        if (!$category || empty($category->category_code)) {
            return null;
        }

        $prefix = strtoupper($category->category_code);

        $lastNumber = 0;
        Product::where('category_id', $categoryId)
            ->where('product_search_code', 'like', $prefix . '-%')
            ->pluck('product_search_code')
            ->each(function ($code) use (&$lastNumber) {
                $number = (int) substr($code, strrpos($code, '-') + 1);
                if ($number > $lastNumber) {
                    $lastNumber = $number;
                }
            });

        return $prefix . '-' . str_pad($lastNumber + 1, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));

        $productsQuery = Product::select([
            'id',
            'name',
            'barcode',
            'brand_id',
            'category_id',
            'type_id',
            'discount_id',
            'tax_id',
            'purchase_price',
            'wholesale_price',
            'retail_price',
            'market_price',
            'shop_quantity',
            'shop_low_stock_margin',
            'purchase_unit_id',
            'sales_unit_id',
            'transfer_unit_id',
            'purchase_to_transfer_rate',
            'transfer_to_sales_rate',
            'return_product',
            'batch_tracking_enabled',
            'expiry_date_required',
            'status',
            'created_at',
            'updated_at'
        ])->with([
            'brand',
            'category',
            'type',
            'discount',
            'tax',
            'purchaseUnit',
            'salesUnit',
            'transferUnit',
            'batches.supplier'
        ]);

        if ($search !== '') {
            $productsQuery->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhereHas('brand', function ($brandQuery) use ($search) {
                        $brandQuery->where('name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('category', function ($categoryQuery) use ($search) {
                        $categoryQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        $products = $productsQuery
        ->orderBy('id', 'desc')
        ->paginate(10)
        ->withQueryString();

        $brands = Brand::where('status', '!=', 0)
            ->orderBy('id', 'desc')
            ->get();

        $categories = Category::where('status', '!=', 0)
            ->orderBy('id', 'desc')
            ->get();

        $types = Type::where('status', '!=', 0)
            ->orderBy('id', 'desc')
            ->get();

        $measurementUnits = MeasurementUnit::where('status', '!=', 0)
            ->orderBy('id', 'desc')
            ->get();

        $discounts = Discount::where('status', '!=', 0)
            ->orderBy('id', 'desc')
            ->get();

        $taxes = Tax::where('status', '!=', 0)
            ->orderBy('id', 'desc')
            ->get();

        $currencySymbol = CompanyInformation::first();

        // GRN Statistics for the summary box
        $grnStats = [
            'total' => GoodsReceivedNote::count(),
            'this_month' => GoodsReceivedNote::whereMonth('created_at', Carbon::now()->month)
                ->whereYear('created_at', Carbon::now()->year)
                ->count(),
            'total_value' => GoodsReceivedNote::sum('subtotal') ?? 0,
            'recent' => GoodsReceivedNote::select('id', 'goods_received_note_no', 'subtotal', 'created_at')
                ->orderBy('created_at', 'desc')
                ->limit(5)
                ->get(),
        ];

        return Inertia::render('Products/Index', [
            'products' => $products,
            'brands' => $brands,
            'categories' => $categories,
            'types' => $types,
            'measurementUnits' => $measurementUnits,
            'discounts' => $discounts,
            'currencySymbol' => $currencySymbol,
            'taxes' => $taxes,
            'grnStats' => $grnStats,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $brands = Brand::all();
        $categories = Category::all();
        $types = Type::all();
        $measurementUnits = MeasurementUnit::where('status', '!=', 0)->get();
        $discounts = Discount::all();
        $taxes = Tax::all();
        $units = Unit::all();

        return Inertia::render('Products/Create', [
            'brands' => $brands,
            'categories' => $categories,
            'types' => $types,
            'discounts' => $discounts,
            'taxes' => $taxes,
            'measurementUnits' => $measurementUnits,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'barcode' => 'nullable|string|unique:products,barcode',
            'brand_id' => 'nullable|exists:brands,id',
            'category_id' => 'nullable|exists:categories,id',
            'type_id' => 'nullable|exists:types,id',
            'discount_id' => 'nullable|exists:discounts,id',
            'tax_id' => 'nullable|exists:taxes,id',

            'quantity' => 'required|numeric|min:0',
            'batch_number' => ['nullable', 'string', 'regex:/^BATCH-\d{8}-\d{4}$/'],
            'expire_date' => 'nullable|date',
            'shop_quantity' => 'nullable|numeric|min:0',
            'shop_low_stock_margin' => 'nullable|numeric|min:0',

            'purchase_price' => 'nullable|numeric|min:0',
            'wholesale_price' => 'nullable|numeric|min:0',
            'retail_price' => 'nullable|numeric|min:0',
            'market_price' => 'nullable|numeric|min:0',

            'return_product' => 'nullable|boolean',
            'batch_tracking_enabled' => 'nullable|boolean',
            'expiry_date_required' => 'nullable|boolean',

            'purchase_unit_id' => 'nullable|exists:measurement_units,id',
            'sales_unit_id' => 'nullable|exists:measurement_units,id',
            'transfer_unit_id' => 'nullable|exists:measurement_units,id',

            'purchase_to_transfer_rate' => 'nullable|numeric|min:0',
            'transfer_to_sales_rate' => 'nullable|numeric|min:0',

            'status' => 'required|integer|in:0,1',
        ]);

        $openingQuantity = (float) $validated['quantity'];
        $openingBatchNumber = $validated['batch_number'] ?? $this->generateBatchNumber();
        $openingExpiryDate = $validated['expire_date'] ?? null;
        unset($validated['quantity'], $validated['batch_number'], $validated['expire_date']);

        // Generate barcode if empty
        if (empty($validated['barcode'])) {
            $validated['barcode'] = $this->generateBarcode();
        }

        // Return product convert to boolean
        $validated['return_product'] = $request->boolean('return_product');
        $validated['batch_tracking_enabled'] = $request->boolean('batch_tracking_enabled');
        $validated['expiry_date_required'] = $request->boolean('expiry_date_required');
        $this->validateBatchSettings($request, null);

        // Auto-generate search code from category's category_code
        $validated['product_search_code'] = $this->generateProductSearchCode($validated['category_id'] ?? null);

        DB::transaction(function () use ($validated, $openingQuantity, $openingExpiryDate, $openingBatchNumber) {
            $product = Product::create($validated);
            $this->saveOpeningBatch($product, $openingQuantity, $openingExpiryDate, true, $openingBatchNumber);
        });

        return redirect()->route('products.index')
            ->with('success', 'Product created successfully.');
    }


    /**
     * Display the specified resource.
     */
    public function show(Product $product)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Product $product)
    {
        $brands = Brand::all();
        $categories = Category::all();
        $types = Type::all();
        $measurementUnits = MeasurementUnit::where('status', '!=', 0)->get();
        $discounts = Discount::all();
        $taxes = Tax::all();
        $units = Unit::all();

        return Inertia::render('Products/Edit', [
            'product' => $product,
            'brands' => $brands,
            'categories' => $categories,
            'types' => $types,
            'discounts' => $discounts,
            'taxes' => $taxes,
            'measurementUnits' => $measurementUnits,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Product $product)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'barcode' => 'nullable|string|unique:products,barcode,' . $product->id,
            'brand_id' => 'nullable|exists:brands,id',
            'category_id' => 'nullable|exists:categories,id',
            'type_id' => 'nullable|exists:types,id',
            'discount_id' => 'nullable|exists:discounts,id',
            'tax_id' => 'nullable|exists:taxes,id',
            'quantity' => 'required|numeric|min:0',
            'expire_date' => 'nullable|date',
            'shop_quantity' => 'nullable|numeric|min:0',
            'shop_low_stock_margin' => 'nullable|numeric|min:0',

            'purchase_price' => 'nullable|numeric|min:0',
            'wholesale_price' => 'nullable|numeric|min:0',
            'retail_price' => 'nullable|numeric|min:0',
            'market_price' => 'nullable|numeric|min:0',
            'return_product' => 'nullable|boolean',
            'batch_tracking_enabled' => 'nullable|boolean',
            'expiry_date_required' => 'nullable|boolean',
            'purchase_unit_id' => 'nullable|exists:measurement_units,id',
            'sales_unit_id' => 'nullable|exists:measurement_units,id',
            'transfer_unit_id' => 'nullable|exists:measurement_units,id',
            'purchase_to_transfer_rate' => 'nullable|numeric|min:0',
            'transfer_to_sales_rate' => 'nullable|numeric|min:0',
            'status' => 'required|integer|in:0,1',
        ]);

        $openingQuantity = (float) $validated['quantity'];
        $openingExpiryDate = $validated['expire_date'] ?? null;
        unset($validated['quantity'], $validated['expire_date']);

        // Generate barcode if product doesn't have one
        if (empty($product->barcode) && empty($validated['barcode'])) {
            $validated['barcode'] = $this->generateBarcode();
        }

        // Convert return_product to boolean
        $validated['return_product'] = $request->boolean('return_product');
        $this->validateBatchSettings($request, $product);
        if ($request->has('batch_tracking_enabled')) {
            $validated['batch_tracking_enabled'] = $request->boolean('batch_tracking_enabled');
        }
        if ($request->has('expiry_date_required')) {
            $validated['expiry_date_required'] = $request->boolean('expiry_date_required');
        }

        $openingBatchNumber = $this->getOpeningBatchNumber($product);

        DB::transaction(function () use ($product, $validated, $openingQuantity, $openingExpiryDate, $openingBatchNumber) {
            $product->update($validated);
            $this->saveOpeningBatch($product, $openingQuantity, $openingExpiryDate, false, $openingBatchNumber);
        });

        return redirect()->route('products.index')
            ->with('success', 'Product updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Product $product)
    {
        try {
            if ((int) $product->status === 2) {
                return redirect()->back()->with('error', 'The default product cannot be deleted.');
            }

            // Set status to inactive before soft deleting
            $product->status = 0;
            $product->save();

            // Soft delete the product
            $product->delete();

            return redirect()->route('products.index')->with('success', 'Product deleted successfully');
        } catch (\Exception $e) {
            return redirect()->back()->withErrors(['error' => 'Failed to delete product: ' . $e->getMessage()]);
        }
    }

    /**
     * Duplicate a product
     */
    public function duplicate(Request $request, Product $product)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'barcode' => 'nullable|string|unique:products,barcode',
            'brand_id' => 'nullable|exists:brands,id',
            'category_id' => 'nullable|exists:categories,id',
            'type_id' => 'nullable|exists:types,id',
            'discount_id' => 'nullable|exists:discounts,id',
            'tax_id' => 'nullable|exists:taxes,id',
            'quantity' => 'required|numeric|min:0',
            'expire_date' => 'nullable|date',
            'shop_quantity' => 'nullable|numeric|min:0',
            'shop_low_stock_margin' => 'nullable|numeric|min:0',

            'store_quantity_in_purchase_unit' => 'nullable|numeric|min:0',
            'store_low_stock_margin' => 'nullable|numeric|min:0',

            'purchase_price' => 'nullable|numeric|min:0',
            'wholesale_price' => 'nullable|numeric|min:0',
            'retail_price' => 'nullable|numeric|min:0',
            'market_price' => 'nullable|numeric|min:0',
            'return_product' => 'nullable|boolean',
            'batch_tracking_enabled' => 'nullable|boolean',
            'expiry_date_required' => 'nullable|boolean',
            'purchase_unit_id' => 'nullable|exists:measurement_units,id',
            'sales_unit_id' => 'nullable|exists:measurement_units,id',
            'transfer_unit_id' => 'nullable|exists:measurement_units,id',
            'purchase_to_transfer_rate' => 'nullable|numeric|min:0',
            'transfer_to_sales_rate' => 'nullable|numeric|min:0',

            'status' => 'required|integer|in:0,1',
        ]);

        $openingQuantity = (float) $validated['quantity'];
        $openingBatchNumber = $this->generateBatchNumber();
        $openingExpiryDate = $validated['expire_date'] ?? null;
        unset($validated['quantity'], $validated['expire_date']);

        // Auto-generate barcode if not provided
        if (empty($validated['barcode'])) {
            $validated['barcode'] = $this->generateBarcode();
        }

        // Boolean cast
        $validated['return_product'] = $request->boolean('return_product');
        $validated['batch_tracking_enabled'] = $request->boolean('batch_tracking_enabled');
        $validated['expiry_date_required'] = $request->boolean('expiry_date_required');
        $this->validateBatchSettings($request, null);

        // Auto-generate search code from category's category_code
        $validated['product_search_code'] = $this->generateProductSearchCode($validated['category_id'] ?? null);

        DB::transaction(function () use ($validated, $openingQuantity, $openingExpiryDate, $openingBatchNumber) {
            $product = Product::create($validated);
            $this->saveOpeningBatch($product, $openingQuantity, $openingExpiryDate, true, $openingBatchNumber);
        });

        return redirect()->route('products.index')->with('success', 'Product duplicated successfully!');
    }

    public function stockUpdate(Request $request, Product $product, BatchInventoryService $batchInventory)
    {
        $validated = $request->validate([
            'batch_number' => ['required', 'string', 'regex:/^BATCH-\d{8}-\d{4}$/'],
            'quantity' => 'required|numeric|min:0.01',
            'purchase_price' => 'required|numeric|min:0',
            'selling_price' => 'required|numeric|min:0',
            'wholesale_price' => 'required|numeric|min:0',
            'expiry_date' => [$product->expiry_date_required ? 'required' : 'nullable', 'date'],
        ]);

        DB::transaction(function () use ($product, $validated, $batchInventory) {
            $lockedProduct = Product::query()
                ->whereKey($product->id)
                ->lockForUpdate()
                ->firstOrFail();

            $batchInventory->receiveManual(
                $lockedProduct,
                $validated['batch_number'],
                $validated['expiry_date'] ?? null,
                (float) $validated['quantity'],
                (float) $validated['purchase_price'],
                (float) $validated['selling_price'],
                (float) $validated['wholesale_price']
            );
        });

        return back()->with('success', 'Stock updated successfully.');
    }

    private function validateBatchSettings(Request $request, ?Product $product): void
    {
        $tracksBatches = $request->has('batch_tracking_enabled')
            ? $request->boolean('batch_tracking_enabled')
            : (bool) ($product?->batch_tracking_enabled);
        $requiresExpiry = $request->has('expiry_date_required')
            ? $request->boolean('expiry_date_required')
            : (bool) ($product?->expiry_date_required);

        if ($requiresExpiry && !$tracksBatches) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'expiry_date_required' => 'Expiry tracking requires batch tracking to be enabled.',
            ]);
        }

        if (!$product) {
            if ($tracksBatches && (float) $request->input('shop_quantity', 0) > 0) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'shop_quantity' => 'Batch-tracked products must receive their opening stock through a GRN.',
                ]);
            }

            if (
                $tracksBatches
                && $requiresExpiry
                && (float) $request->input('quantity', 0) > 0
                && !$request->filled('expire_date')
            ) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'expire_date' => 'An expiry date is required for the opening batch.',
                ]);
            }

            return;
        }

        if ($tracksBatches && !$product->batch_tracking_enabled) {
            $knownBatchStock = (float) $product->batches()->sum('available_sales_quantity');
            if (abs((float) $product->shop_quantity - $knownBatchStock) > 0.00001) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'Existing stock must be fully reconciled to batches before enabling batch tracking.',
                ]);
            }
        }

        if (!$tracksBatches && $product->batch_tracking_enabled) {
            $hasBatchHistory = $product->batches()
                ->where(function ($query) {
                    $query->where('received_sales_quantity', '>', 0)
                        ->orWhere('available_sales_quantity', '>', 0)
                        ->orWhere('quarantined_quantity', '>', 0);
                })
                ->exists();
            if ($hasBatchHistory) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'Batch tracking cannot be disabled after batch stock has been received.',
                ]);
            }
        }

        if ($requiresExpiry && !$product->expiry_date_required) {
            $hasUnidentifiedExpiryStock = $product->batches()
                ->where('available_sales_quantity', '>', 0)
                ->whereNull('expiry_date')
                ->exists();
            if ($hasUnidentifiedExpiryStock) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'expiry_date_required' => 'Every active batch needs an expiry date before requiring expiry tracking.',
                ]);
            }
        }
    }

    private function generateBatchNumber(): string
    {
        $randomNumber = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);

        return 'BATCH-' . now()->format('Ymd') . '-' . $randomNumber;
    }

    private function getOpeningBatchNumber(Product $product): string
    {
        if ($product->batches()->where('batch_number', 'OPENING')->exists()) {
            return 'OPENING';
        }

        return $product->batches()
            ->whereNull('goods_received_note_id')
            ->where('batch_number', 'like', 'BATCH-%')
            ->orderBy('id')
            ->value('batch_number') ?? 'OPENING';
    }

    private function saveOpeningBatch(
        Product $product,
        float $quantity,
        ?string $expiryDate,
        bool $initializeShopQuantity,
        string $batchNumber = 'OPENING'
    ): void {
        $batch = $product->batches()->firstOrNew(['batch_number' => $batchNumber]);

        if ($quantity > 0 || $expiryDate !== null || $batch->exists || $batchNumber !== 'OPENING') {
            $batch->expiry_date = $expiryDate;
            $batch->available_sales_quantity = $quantity;
            $batch->received_sales_quantity = $quantity;
            $batch->quarantined_quantity = 0;

            if (!$batch->exists) {
                $batch->purchase_price = $product->purchase_price ?? 0;
                $batch->selling_price = $product->retail_price ?? 0;
                $batch->wholesale_price = $product->wholesale_price ?? 0;
            }

            $batch->save();
        }

        if ($product->batch_tracking_enabled) {
            if ($quantity > 0 || $batch->exists) {
                app(BatchInventoryService::class)->syncSellableQuantity($product);
            }
        } elseif ($initializeShopQuantity && $quantity > 0) {
            $product->shop_quantity = $quantity;
            $product->save();
        }
    }

    /**
     * Log activity to activity_logs table
     */
    public function logActivity(Request $request)
    {
        $validated = $request->validate([
            'action' => 'required|string',
            'module' => 'required|string',
            'details' => 'required',
        ]);

        // Accept details as string or array
        $details = $validated['details'];
        if (is_array($details) || is_object($details)) {
            $details = json_encode($details);
        }

        ActivityLog::create([
            'user_id' => Auth::id(),
            'action' => $validated['action'],
            'module' => $validated['module'],
            'details' => $details,
        ]);

        return response()->json(['success' => true]);
    }

    /**
     * Get purchase price using FIFO (First In First Out) method
     * Returns the purchase price from the oldest GRN that has available quantity for the product
     * 
     * @param int $productId - The product ID
     * @return float|null - The FIFO purchase price or null if no stock available
     */
    public function getFifoPurchasePrice($productId)
    {
        $grnProduct = \App\Models\GoodsReceivedNoteProduct::with('grn')
            ->where('product_id', $productId)
            ->whereHas('grn', function ($query) {
                $query->where('status', '!=', 0); // Only active GRNs
            })
            ->orderBy('created_at', 'asc') // Oldest first
            ->first();

        return $grnProduct ? $grnProduct->purchase_price : null;
    }

    /**
     * Get purchase price by batch number
     * Returns the purchase price for a specific product-batch combination
     * 
     * @param int $productId - The product ID
     * @param string $batchNumber - The batch number (e.g., BATCH-20260120-5432)
     * @return float|null - The purchase price for that batch or null if not found
     */
    public function getPurchasePriceByBatch($productId, $batchNumber)
    {
        $grnProduct = \App\Models\GoodsReceivedNoteProduct::where('product_id', $productId)
            ->where('batch_number', $batchNumber)
            ->first();

        return $grnProduct ? $grnProduct->purchase_price : null;
    }

    /**
     * API endpoint to get pricing info by batch number
     * Used by frontend to auto-populate purchase price field based on selected batch
     */
    public function getPricingInfoByBatch(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'batch_number' => 'required|string',
        ]);

        $purchasePrice = $this->getPurchasePriceByBatch($validated['product_id'], $validated['batch_number']);

        if (!$purchasePrice) {
            return response()->json([
                'success' => false,
                'message' => 'No purchase price found for this product-batch combination',
                'purchase_price' => null,
            ], 404);
        }

        return response()->json([
            'success' => true,
            'purchase_price' => $purchasePrice,
            'batch_number' => $validated['batch_number'],
            'source' => 'Batch Tracking',
            'message' => 'Purchase price fetched from batch record',
        ]);
    }

    /**
     * API endpoint to get FIFO purchase price for a product
     * Used by frontend to auto-populate purchase price field
     */
    public function getFifoPricingInfo(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
        ]);

        $fifoPurchasePrice = $this->getFifoPurchasePrice($validated['product_id']);

        return response()->json([
            'purchase_price' => $fifoPurchasePrice,
            'source' => 'FIFO',
            'message' => $fifoPurchasePrice ? 'Price fetched from oldest GRN' : 'No stock available in GRN',
        ]);
    }
}
