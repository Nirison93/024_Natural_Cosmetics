<template>
  <Head title="Stock Report" />

  <AppLayout>
    <div class="stock-report-page min-h-screen bg-gray-50 p-4 sm:p-6">
      <header class="no-print mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
          <button
            type="button"
            class="rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100"
            @click="goToReportsTab"
          >
            ← {{ $t('common.back') }}
          </button>
          <div>
            <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">
              {{ $t('reports.stock_report') }}
            </h1>
            <p class="mt-1 text-sm text-gray-500">Current stock position and sales performance for the selected period</p>
          </div>
        </div>
        <div class="flex flex-wrap gap-2">
          <button
            type="button"
            class="rounded-md bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800"
            @click="exportCsv"
          >
            Export CSV
          </button>
          <button
            type="button"
            class="rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-100"
            @click="printReport"
          >
            Print
          </button>
        </div>
      </header>

      <section class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <article class="rounded-lg border-l-4 border-slate-500 bg-white p-5 shadow-sm">
          <p class="text-sm font-semibold text-gray-600">Value of Stock on Hand</p>
          <p class="mt-2 text-2xl font-bold text-gray-900">{{ formatCurrency(totals.stock_valuation) }}</p>
          <p class="mt-2 text-xs leading-5 text-gray-500">Current available quantity × purchase price</p>
        </article>
        <article class="rounded-lg border-l-4 border-blue-600 bg-white p-5 shadow-sm">
          <p class="text-sm font-semibold text-gray-600">Item Sales Revenue</p>
          <p class="mt-2 text-2xl font-bold text-blue-700">{{ formatCurrency(totals.total_item_sales) }}</p>
          <p class="mt-2 text-xs leading-5 text-gray-500">Net revenue from items sold in the selected date range</p>
        </article>
        <article class="rounded-lg border-l-4 border-amber-500 bg-white p-5 shadow-sm">
          <p class="text-sm font-semibold text-gray-600">Cost of Goods Sold (COGS)</p>
          <p class="mt-2 text-2xl font-bold text-gray-900">{{ formatCurrency(totals.total_cogs) }}</p>
          <p class="mt-2 text-xs leading-5 text-gray-500">Purchase cost of sold items: quantity sold × purchase price per unit</p>
        </article>
        <article class="rounded-lg border-l-4 border-emerald-600 bg-white p-5 shadow-sm">
          <p class="text-sm font-semibold text-gray-600">Estimated Net Profit</p>
          <p class="mt-2 text-2xl font-bold" :class="totals.total_net_profit >= 0 ? 'text-emerald-700' : 'text-red-700'">
            {{ formatCurrency(totals.total_net_profit) }}
          </p>
          <p class="mt-2 text-xs leading-5 text-gray-500">
            Revenue − COGS · Margin {{ Number(totals.profit_margin || 0).toFixed(2) }}%
          </p>
        </article>
      </section>

      <aside class="mb-5 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm leading-6 text-blue-950">
        <strong>How to read this report:</strong>
        Stock quantity and stock valuation show the current position. Date filters affect sales, COGS and profit only.
        Profit is an estimate based on each product's current purchase price; it may differ from historical purchase cost.
      </aside>

      <section class="no-print mb-5 rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
        <div class="mb-4">
          <h2 class="font-semibold text-gray-900">Filter report</h2>
          <p class="mt-1 text-xs text-gray-500">Choose a date range for sales figures, and use the other filters to narrow products.</p>
        </div>
        <form class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-6" @submit.prevent="applyFilters">
          <label class="text-sm font-medium text-gray-700">
            Product name, barcode or SKU
            <input
              v-model="form.search"
              type="search"
              maxlength="100"
              placeholder="Name, barcode or SKU"
              class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"
            />
          </label>
          <label class="text-sm font-medium text-gray-700">
            Sales date — from
            <input
              v-model="form.start_date"
              type="date"
              class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"
            />
          </label>
          <label class="text-sm font-medium text-gray-700">
            Sales date — to
            <input
              v-model="form.end_date"
              type="date"
              class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"
            />
          </label>
          <label class="text-sm font-medium text-gray-700">
            Category
            <select
              v-model="form.category_id"
              class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"
            >
              <option value="">All categories</option>
              <option v-for="category in categories" :key="category.id" :value="String(category.id)">
                {{ category.name }}
              </option>
            </select>
          </label>
          <label class="text-sm font-medium text-gray-700">
            Brand
            <select
              v-model="form.brand_id"
              class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"
            >
              <option value="">All brands</option>
              <option v-for="brand in brands" :key="brand.id" :value="String(brand.id)">
                {{ brand.name }}
              </option>
            </select>
          </label>
          <label class="text-sm font-medium text-gray-700">
            Stock status
            <select
              v-model="form.stock_status"
              class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"
            >
              <option value="">All statuses</option>
              <option value="in_stock">In Stock</option>
              <option value="low_stock">Low Stock</option>
              <option value="out_of_stock">Out of Stock</option>
            </select>
            <span class="mt-1 block text-xs font-normal text-gray-500">Low stock means at or below reorder level.</span>
          </label>
          <div class="flex items-end gap-2 sm:col-span-2 lg:col-span-6">
            <button type="submit" class="rounded-md bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800">
              Apply Filters
            </button>
            <button
              type="button"
              class="rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-100"
              @click="resetFilters"
            >
              Reset
            </button>
          </div>
        </form>
      </section>

      <section class="rounded-lg border border-gray-200 bg-white shadow-sm">
        <div class="border-b border-gray-200 px-4 py-3">
          <h2 class="font-semibold text-gray-900">Product-by-product breakdown</h2>
          <p class="text-xs text-gray-500">
            {{ productsStock.total || 0 }} products · {{ formatQuantity(totals.stock_quantity) }} units currently in stock
          </p>
        </div>

        <!-- Column headings (desktop only) -->
        <div class="report-grid hidden bg-gray-100 px-4 py-2 text-xs font-bold uppercase tracking-wide text-gray-600 lg:grid">
          <div>Product</div>
          <div class="text-indigo-800">Stock</div>
          <div class="text-indigo-800">Stock Value</div>
          <div class="text-blue-800">Sales</div>
          <div class="text-amber-800">COGS &amp; Profit</div>
          <div class="text-violet-800">Prices</div>
        </div>

        <!-- Rows -->
        <div class="divide-y divide-gray-100">
          <div
            v-for="product in productsStock.data"
            :key="product.id"
            class="report-grid grid grid-cols-2 gap-x-6 gap-y-3 px-4 py-3 text-sm hover:bg-blue-50/40"
          >
            <!-- Product -->
            <div class="col-span-2 lg:col-span-1">
              <div class="flex items-start justify-between gap-2 lg:block">
                <div class="font-semibold leading-tight text-gray-900">{{ product.name }}</div>
                <span
                  class="inline-flex whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-semibold lg:mt-1"
                  :class="statusClass(product.stock_status)"
                >
                  {{ product.stock_status }}
                </span>
              </div>
              <div class="mt-1 text-xs text-gray-500">SKU: {{ product.sku }}</div>
              <div class="text-xs text-gray-500">{{ product.category_name }} · {{ product.brand_name }}</div>
            </div>

            <!-- Stock -->
            <div class="space-y-0.5">
              <p class="text-[11px] font-bold uppercase text-indigo-800 lg:hidden">Stock</p>
              <div class="flex justify-between gap-2">
                <span class="text-gray-500">Available</span>
                <span class="font-semibold tabular-nums">{{ formatQuantity(product.shop_quantity) }}</span>
              </div>
              <div class="flex justify-between gap-2">
                <span class="text-gray-500">Cost </span>
                <span class="tabular-nums">{{ formatCurrency(product.purchase_price) }}</span>
              </div>
            </div>

            <!-- Stock Value -->
            <div class="space-y-0.5">
              <p class="text-[11px] font-bold uppercase text-indigo-800 lg:hidden">Stock Value</p>
              <div class="flex justify-between gap-2">
                <span class="text-gray-500">Cost</span>
                <span class="tabular-nums">{{ formatCurrency(product.total_product_cost) }}</span>
              </div>
              <div class="flex justify-between gap-2">
                <span class="text-gray-500">Retail</span>
                <span class="tabular-nums">{{ formatCurrency(product.total_expected_retail_value) }}</span>
              </div>
            </div>

            <!-- Sales -->
            <div class="space-y-0.5">
              <p class="text-[11px] font-bold uppercase text-blue-800 lg:hidden">Sales</p>
              <div class="flex justify-between gap-2">
                <span class="text-gray-500">Qty sold</span>
                <span class="font-semibold tabular-nums">{{ formatQuantity(product.total_sold_quantity) }}</span>
              </div>
              <div class="flex justify-between gap-2">
                <span class="text-gray-500">Revenue</span>
                <span class="tabular-nums">{{ formatCurrency(product.total_item_sales_revenue) }}</span>
              </div>
            </div>

            <!-- COGS & Profit -->
            <div class="space-y-0.5">
              <p class="text-[11px] font-bold uppercase text-amber-800 lg:hidden">Sold Cost &amp; Profit</p>
              <div class="flex justify-between gap-2">
                <span
                  class="text-gray-500"
                  title="Cost of Goods Sold: quantity sold multiplied by purchase price per unit"
                >
                  Sold cost (COGS)
                </span>
                <span class="tabular-nums">{{ formatCurrency(product.total_cogs) }}</span>
              </div>
              <div class="flex justify-between gap-2">
                <span class="text-gray-500">Profit</span>
                <span
                  class="font-semibold tabular-nums"
                  :class="product.total_profit >= 0 ? 'text-emerald-700' : 'text-red-700'"
                >
                  {{ formatCurrency(product.total_profit) }}
                </span>
              </div>
            </div>

            <!-- Prices -->
            <div class="space-y-0.5">
              <p class="text-[11px] font-bold uppercase text-violet-800 lg:hidden">Prices</p>
              <div class="flex justify-between gap-2">
                <span class="text-gray-500">Retail</span>
                <span class="tabular-nums">{{ formatCurrency(product.retail_price) }}</span>
              </div>
              <div class="flex justify-between gap-2">
                <span class="text-gray-500">Wholesale</span>
                <span class="tabular-nums">{{ formatCurrency(product.wholesale_price) }}</span>
              </div>
              <div class="flex justify-between gap-2">
                <span class="text-gray-500">Discount</span>
                <span>{{ product.discount_display }}</span>
              </div>
            </div>
          </div>

          <div v-if="!productsStock.data?.length" class="px-4 py-10 text-center text-gray-500">
            {{ $t('reports.no_data') }}
          </div>
        </div>

        <!-- Filtered totals -->
        <div
          v-if="productsStock.data?.length"
          class="report-grid grid grid-cols-2 gap-x-6 gap-y-3 border-t-2 border-gray-300 bg-gray-100 px-4 py-3 text-sm font-semibold text-gray-900"
        >
          <div class="col-span-2 lg:col-span-1">Filtered totals</div>
          <div class="flex justify-between gap-2">
            <span class="font-normal text-gray-500">Qty</span>
            <span class="tabular-nums">{{ formatQuantity(totals.stock_quantity) }}</span>
          </div>
          <div class="space-y-0.5">
            <div class="flex justify-between gap-2">
              <span class="font-normal text-gray-500">Cost</span>
              <span class="tabular-nums">{{ formatCurrency(totals.stock_valuation) }}</span>
            </div>
            <div class="flex justify-between gap-2">
              <span class="font-normal text-gray-500">Retail</span>
              <span class="tabular-nums">{{ formatCurrency(totals.expected_retail_value) }}</span>
            </div>
          </div>
          <div class="space-y-0.5">
            <div class="flex justify-between gap-2">
              <span class="font-normal text-gray-500">Qty sold</span>
              <span class="tabular-nums">{{ formatQuantity(totals.total_sold_quantity) }}</span>
            </div>
            <div class="flex justify-between gap-2">
              <span class="font-normal text-gray-500">Revenue</span>
              <span class="tabular-nums">{{ formatCurrency(totals.total_item_sales) }}</span>
            </div>
          </div>
          <div class="space-y-0.5">
            <div class="flex justify-between gap-2">
              <span
                class="font-normal text-gray-500"
                title="Cost of Goods Sold: quantity sold multiplied by purchase price per unit"
              >
                Sold cost (COGS)
              </span>
              <span class="tabular-nums">{{ formatCurrency(totals.total_cogs) }}</span>
            </div>
            <div class="flex justify-between gap-2">
              <span class="font-normal text-gray-500">Profit</span>
              <span class="tabular-nums">{{ formatCurrency(totals.total_net_profit) }}</span>
            </div>
          </div>
          <div></div>
        </div>

        <!-- Pagination -->
        <div
          v-if="productsStock.data?.length"
          class="no-print flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 px-4 py-3"
        >
          <p class="text-sm text-gray-600">
            Showing {{ productsStock.from }}–{{ productsStock.to }} of {{ productsStock.total }} products
          </p>
          <nav class="flex flex-wrap gap-1" aria-label="Pagination">
            <template v-for="(link, index) in productsStock.links" :key="index">
              <a
                v-if="link.url"
                :href="link.url"
                class="rounded border px-3 py-1.5 text-sm"
                :class="link.active ? 'border-blue-700 bg-blue-700 text-white' : 'border-gray-300 text-gray-700 hover:bg-gray-100'"
                v-html="link.label"
                @click.prevent="router.visit(link.url, { preserveState: true, preserveScroll: true })"
              />
              <span v-else class="rounded border border-gray-200 px-3 py-1.5 text-sm text-gray-400" v-html="link.label" />
            </template>
          </nav>
        </div>
      </section>
    </div>
  </AppLayout>
</template>

<script setup>
import { Head, router } from "@inertiajs/vue3";
import { reactive } from "vue";
import { logActivity } from "@/composables/useActivityLog";
import { useDashboardNavigation } from "@/composables/useDashboardNavigation";

const props = defineProps({
  productsStock: { type: Object, required: true },
  totals: { type: Object, required: true },
  categories: { type: Array, default: () => [] },
  brands: { type: Array, default: () => [] },
  filters: { type: Object, default: () => ({}) },
});

const { goToReportsTab } = useDashboardNavigation();
const form = reactive({
  search: props.filters.search || "",
  start_date: props.filters.start_date || "",
  end_date: props.filters.end_date || "",
  category_id: props.filters.category_id ? String(props.filters.category_id) : "",
  brand_id: props.filters.brand_id ? String(props.filters.brand_id) : "",
  stock_status: props.filters.stock_status || "",
});

const filterPayload = () => Object.fromEntries(
  Object.entries(form).filter(([, value]) => value !== "")
);

const formatCurrency = (value) => {
  const amount = Number(value) || 0;
  return `LKR ${new Intl.NumberFormat("en-LK", {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(amount)}`;
};

const formatQuantity = (value) => new Intl.NumberFormat("en-LK", {
  maximumFractionDigits: 2,
}).format(Number(value) || 0);

const statusClass = (status) => ({
  "bg-emerald-100 text-emerald-800": status === "In Stock",
  "bg-amber-100 text-amber-800": status === "Low Stock",
  "bg-red-100 text-red-800": status === "Out of Stock",
});

const applyFilters = () => {
  router.get(route("reports.stock"), filterPayload(), {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  });
};

const resetFilters = () => {
  router.get(route("reports.stock"), {}, {
    preserveState: false,
    preserveScroll: false,
  });
};

const exportCsv = async () => {
  await logActivity("create", "stock_report", {
    action: "export_csv",
    total_products: props.productsStock.total || 0,
  });
  window.location.href = route("reports.export.product-stock.excel", filterPayload());
};

const printReport = () => window.print();
</script>

<style scoped>
/* Desktop: 6 columns, no horizontal scroll */
@media (min-width: 1024px) {
  .report-grid {
    display: grid;
    grid-template-columns: 2.2fr 1.2fr 1.5fr 1.4fr 1.5fr 1.4fr;
  }
}

@media print {
  .stock-report-page {
    min-height: 0;
    background: #fff;
    padding: 0;
  }

  .no-print {
    display: none !important;
  }

  .report-grid {
    display: grid !important;
    grid-template-columns: 2.2fr 1.2fr 1.5fr 1.4fr 1.5fr 1.4fr;
    font-size: 8px;
    padding: 3px 4px !important;
    break-inside: avoid;
  }
}
</style>