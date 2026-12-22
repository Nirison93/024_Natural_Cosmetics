<template>
  <Head title="New Sale" />

  <AppLayout>
    <div
      v-if="requiresOpeningBalance"
      class="fixed inset-0 z-[999] flex items-center justify-center bg-black/70 p-4"
    >
      <div class="max-h-[90vh] w-full max-w-md overflow-y-auto rounded-2xl bg-white p-6 shadow-2xl">
        <h2 class="text-2xl font-bold text-gray-900">Open Cash Drawer</h2>
        <p class="mt-2 text-sm text-gray-600">
          Enter the number of each denomination in the drawer before creating invoices.
        </p>

        <div class="mt-4 grid grid-cols-2 gap-3">
          <label
            v-for="denomination in denominations"
            :key="denomination"
            class="text-sm font-medium text-gray-700"
          >
            {{ page.props.currency || 'Rs.' }} {{ denomination }}
            <input
              v-model.number="openingForm.opening_denominations[denomination]"
              type="number"
              min="0"
              step="1"
              :aria-label="`Opening count for ${denomination}`"
              class="mt-1 w-full rounded-[5px] border border-gray-300 bg-white px-3 py-2 text-gray-800 focus:border-blue-500 focus:ring-2 focus:ring-blue-500"
            />
            <span
              v-if="openingForm.errors[`opening_denominations.${denomination}`]"
              class="mt-1 block text-xs text-red-500"
            >
              {{ openingForm.errors[`opening_denominations.${denomination}`] }}
            </span>
          </label>
        </div>
        <p v-if="openingForm.errors.opening_denominations" class="mt-2 text-sm text-red-500">
          {{ openingForm.errors.opening_denominations }}
        </p>
        <div class="mt-4 flex justify-between rounded-lg bg-gray-50 p-3 font-semibold text-gray-800">
          <span>Opening Balance</span>
          <span>{{ page.props.currency || 'Rs.' }} {{ openingTotal.toFixed(2) }}</span>
        </div>

        <button
          @click="submitOpeningBalance"
          :disabled="openingForm.processing"
          class="mt-5 w-full rounded-[5px] bg-blue-600 px-4 py-2.5 font-semibold text-white transition hover:bg-blue-700 disabled:opacity-60"
        >
          {{ openingForm.processing ? 'Saving...' : 'Save Opening Balance' }}
        </button>
      </div>
    </div>

    <div class="h-screen bg-gray-50 p-6 flex flex-col overflow-hidden">
      <div class="flex flex-col flex-1 min-h-0">
        <!-- Quotation Selector - Convert Quotation to Sale -->
        <div
          v-if="quotations && quotations.length > 0"
          class="bg-white rounded-xl p-3 shadow-sm mb-3 border border-gray-200 flex-shrink-0"
        >
          <div class="grid grid-cols-1 lg:grid-cols-3 gap-3 items-end">
            <div class="lg:col-span-2">
              <label class="block text-xs font-semibold text-gray-700 mb-1"
                >📋 Load from Quotation (Convert to Sale)</label
              >
              <select
                v-model="selectedQuotationId"
                class="w-full px-4 py-2.5 bg-white text-gray-800 border border-gray-300 rounded-[5px] focus:ring-2 focus:ring-blue-500 focus:border-blue-500 font-medium"
              >
                <option value="">-- Select a Quotation --</option>
                <option v-for="q in quotations" :key="q.id" :value="q.id">
                  {{ q.quotation_no }} - {{ q.customer_name }} - ({{
                    page.props.currency || "Rs."
                  }}) {{ parseFloat(q.total_amount||0).toFixed(2) }} - {{ q.quotation_date }}
                </option>
              </select>
            </div>
            <div>
              <button
                @click="loadQuotationData"
                :disabled="!selectedQuotationId"
                class="w-full px-4 py-2.5 bg-green-600 hover:bg-green-700 text-white font-semibold rounded-[5px] transition disabled:opacity-50 disabled:cursor-not-allowed"
              >
                📥 Load Quotation
              </button>
            </div>
            <button
              v-if="form.customer_id"
              type="button"
              @click="showCustomerCreditModal = true"
              class="h-[34px] px-2.5 rounded-[5px] border border-blue-200 bg-blue-50 text-blue-700 text-xs font-bold hover:bg-blue-100"
              title="View customer credit history"
            >
              Credit
            </button>
          </div>
        </div>

        <!-- Top Row - All Controls -->
        <div class="grid grid-cols-1 lg:grid-cols-4 gap-3 mb-3 flex-shrink-0">
          <!-- Barcode Scanner -->
          <div
            class="bg-gradient-to-r from-blue-600 to-blue-700 rounded-lg p-2.5 shadow-md"
          >
            <label class="block text-xs font-medium text-blue-100 mb-1"
              >🔍 Scan Barcode</label
            >
            <div class="flex gap-2">
              <input
                ref="barcodeField"
                type="text"
                v-model="barcodeInput"
                @keyup.enter="addByBarcode"
                placeholder="Scan barcode..."
                class="flex-1 px-3 py-1.5 bg-white text-gray-900 rounded-lg focus:ring-2 focus:ring-blue-300 font-mono text-sm"
                autofocus
              />
              <button
                @click="addByBarcode"
                type="button"
                class="px-3 bg-white hover:bg-blue-50 text-blue-700 font-semibold rounded-lg transition text-sm"
              >
                Add
              </button>
            </div>
          </div>

          <!-- Customer Information -->
          <div class="bg-white rounded-xl p-2.5 shadow-sm border border-gray-200">
            <label class="block text-xs font-semibold text-gray-700 mb-1"
              >👤 Customer</label
            >
            <div class="flex gap-2">
              <div class="relative flex-1">
                <Combobox v-model="form.customer_id">
                  <div class="relative">
                    <ComboboxInput
                      class="w-full px-3 py-1.5 bg-white text-gray-800 border border-gray-300 rounded-[5px] focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-sm pr-10 font-medium"
                      :display-value="getCustomerName"
                      placeholder="-- Select Customer --"
                      title="Select Customer"
                      @change="customerSearchQuery = $event.target.value"
                    />
                    <ComboboxOptions
                      class="absolute z-20 mt-1 max-h-56 w-full overflow-auto rounded-[5px] bg-white border border-gray-200 shadow-lg text-sm"
                    >
                      <div
                        v-if="filteredCustomers.length === 0"
                        class="px-3 py-2 text-gray-500"
                      >
                        No customer found
                      </div>
                      <ComboboxOption
                        v-slot="{ active }"
                        :value="''"
                      >
                        <div
                          :class="[
                            active ? 'bg-blue-50 text-blue-700' : 'text-gray-700',
                            'px-3 py-2 cursor-pointer',
                          ]"
                        >
                          -- Select Customer --
                        </div>
                      </ComboboxOption>
                      <ComboboxOption
                        v-for="customer in filteredCustomers"
                        :key="customer.id"
                        v-slot="{ active, selected }"
                        :value="customer.id"
                      >
                        <div
                          :class="[
                            active ? 'bg-blue-50 text-blue-700' : 'text-gray-700',
                            selected ? 'font-semibold' : '',
                            'px-3 py-2 cursor-pointer',
                          ]"
                        >
                          {{ customer.name }}
                        </div>
                      </ComboboxOption>
                    </ComboboxOptions>
                  </div>
                </Combobox>
                <button
                  type="button"
                  @click="openCustomerModal"
                  class="absolute right-1.5 top-1/2 transform -translate-y-1/2 text-blue-600 hover:text-blue-700 hover:bg-blue-50 rounded-full p-1 transition"
                  title="Add New Customer"
                >
                  <svg
                    xmlns="http://www.w3.org/2000/svg"
                    class="w-4 h-4"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke="currentColor"
                    stroke-width="2"
                  >
                    <path
                      stroke-linecap="round"
                      stroke-linejoin="round"
                      d="M12 4v16m8-8H4"
                    />
                  </svg>
                </button>
              </div>
            </div>
          </div>

          <!-- Customer Type / Price -->
          <div class="bg-white rounded-xl p-2.5 shadow-sm border border-gray-200">
            <label class="block text-xs font-semibold text-gray-700 mb-1"
              >💰 Price Type</label
            >
            <div class="grid grid-cols-3 gap-1">
              <label
                class="flex min-w-0 items-center justify-center cursor-pointer rounded-[5px] px-1.5 py-1.5 text-center text-xs transition-all duration-200"
                :class="priceType === 'retail' ? 'bg-blue-700 text-white font-semibold' : 'bg-blue-100 text-blue-700 hover:bg-blue-200 font-medium'"
              >
                <input
                  type="radio"
                  v-model="priceType"
                  value="retail"
                  @change="selectPriceType('retail')"
                  class="sr-only"
                />
                <span>Retail Price</span>
              </label>
              <label
                class="flex min-w-0 items-center justify-center cursor-pointer rounded-[5px] px-1.5 py-1.5 text-center text-xs transition-all duration-200"
                :class="priceType === 'wholesale' ? 'bg-blue-700 text-white font-semibold' : 'bg-blue-100 text-blue-700 hover:bg-blue-200 font-medium'"
              >
                <input
                  type="radio"
                  v-model="priceType"
                  value="wholesale"
                  @change="selectPriceType('wholesale')"
                  class="sr-only"
                />
                <span>Wholesale Price</span>
              </label>
              <label
                class="flex min-w-0 items-center justify-center cursor-pointer rounded-[5px] px-1.5 py-1.5 text-center text-xs transition-all duration-200"
                :class="priceType === 'purchase' ? 'bg-blue-700 text-white font-semibold' : 'bg-blue-100 text-blue-700 hover:bg-blue-200 font-medium'"
              >
                <input
                  type="radio"
                  v-model="priceType"
                  value="purchase"
                  @change="selectPriceType('purchase')"
                  class="sr-only"
                />
                <span>Purchase Price</span>
              </label>
            </div>
          </div>

          <!-- Register / Cash Drawer -->
          <div class="bg-white rounded-xl p-2.5 shadow-sm border border-gray-200">
            <div class="flex items-center justify-between mb-1">
              <label class="text-xs font-semibold text-gray-700">🧾 Register</label>
              <span class="text-xs font-bold text-blue-500 whitespace-nowrap">{{ invoice_no }}</span>
            </div>
            <div class="flex items-center justify-between gap-2">
              <span
                class="rounded-full px-2 py-0.5 text-xs font-semibold"
                :class="isCashDrawerOpen ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'"
              >
                {{ isCashDrawerOpen ? 'OPEN' : 'NOT OPENED' }}
              </span>
              <span class="text-xs text-gray-600 whitespace-nowrap">
                {{ page.props.currency || 'Rs.' }} {{ Number(cashDrawerSummary.expected_balance || 0).toFixed(2) }}
              </span>
            </div>
            <div
              v-if="cashDrawerSummary.difference !== null"
              class="mt-1 text-[10px] font-semibold text-center"
              :class="Number(cashDrawerSummary.difference) === 0 ? 'text-green-700' : 'text-amber-700'"
            >
              Difference: {{ page.props.currency || 'Rs.' }} {{ Number(cashDrawerSummary.difference || 0).toFixed(2) }}
            </div>
            <button
              v-if="isCashDrawerOpen"
              @click="showClosingModal = true"
              class="mt-1.5 w-full rounded-[5px] bg-amber-500 px-3 py-1 text-xs font-semibold text-white transition hover:bg-amber-600"
            >
              Close Drawer
            </button>
          </div>

        </div>

        <!-- Modern POS Workspace: Categories | Product Grid + Cart | Order Summary -->
        <div
          class="pos-main-grid flex-1 min-h-0"
          :style="{ '--cart-row-height': cartRowHeight }"
        >
          <!-- LEFT: Category Sidebar -->
          <div class="category-sidebar-card bg-white rounded-xl shadow-md border border-gray-200 p-3 flex flex-col">
            <h3 class="text-sm font-bold text-gray-700 uppercase tracking-wide px-1 mb-2 flex-shrink-0">
              Categories
            </h3>
            <div class="category-list flex-1 overflow-y-auto space-y-1.5 pr-1">
              <button
                type="button"
                @click="() => { productFilters.category_id = ''; filterProducts(); }"
                class="category-btn"
                :class="productFilters.category_id === '' ? 'category-btn-active' : 'category-btn-inactive'"
              >
                <span class="text-lg leading-none">🗂️</span>
                <span>All Products</span>
              </button>
              <button
                v-for="category in categories"
                :key="category.id"
                type="button"
                @click="() => { productFilters.category_id = category.id; filterProducts(); }"
                class="category-btn"
                :class="productFilters.category_id == category.id ? 'category-btn-active' : 'category-btn-inactive'"
              >
                <span class="text-lg leading-none">📦</span>
                <span class="truncate">{{ category.name }}</span>
              </button>
            </div>
          </div>

          <!-- CENTER: Product Browsing -->
          <div class="product-browse-card bg-white dark:bg-gray-800 rounded-xl shadow-md border border-gray-200 dark:border-gray-700 p-4 flex flex-col">
            <div class="flex items-center gap-1.5 mb-2.5 flex-shrink-0">
              <input
                ref="productSearchField"
                type="text"
                v-model="productFilters.search"
                @input="filterProducts"
                placeholder="🔍 Search by name, code, or barcode..."
                class="flex-1 px-3 py-2 bg-gray-50 dark:bg-gray-700 text-gray-800 dark:text-gray-100 border border-gray-200 dark:border-gray-600 rounded-lg placeholder-gray-400 dark:placeholder-gray-400 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 focus:bg-white dark:focus:bg-gray-700 transition-all text-sm"
              />
              <button
                type="button"
                @click="openProductModal"
                title="Advanced filters (brand, type, discount, stock)"
                class="px-3 py-2 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-100 rounded-lg transition font-medium text-sm flex-shrink-0"
              >
                ⚙️ Filters
              </button>
            </div>

            <div ref="productGridScrollEl" class="product-grid-scroll flex-1 overflow-y-auto" @scroll="onProductGridScroll">
              <div class="product-grid">
                <div
                  v-for="(product, index) in infiniteScrollProducts"
                  :key="product.id"
                  :ref="index === selectedProductIndex ? 'selectedProductCardEl' : undefined"
                  @click="() => { selectedProductIndex = index; addToCart(product); }"
                  class="product-card"
                  :class="{
                    'product-card-active': isProductInCart(product.id),
                    'product-card-selected': index === selectedProductIndex,
                  }"
                >
                  <div class="p-3">
                    <div class="flex items-start justify-between gap-1.5 mb-1.5">
                      <h4
                        class="text-gray-900 dark:text-gray-100 font-semibold text-sm leading-snug line-clamp-2 flex-1"
                        :title="product.name"
                      >
                        {{ product.name }}
                      </h4>
                      <span
                        v-if="isProductInCart(product.id)"
                        class="flex-shrink-0 bg-blue-600 text-white text-[10px] font-bold px-1.5 py-0.5 rounded-full min-w-[18px] text-center"
                      >
                        {{ getProductCartQuantity(product.id) }}
                      </span>
                    </div>

                    <div class="flex items-center justify-between gap-1.5">
                      <div class="flex min-w-0 flex-col">
                        <span class="text-blue-700 dark:text-blue-300 font-bold text-xs">
                          {{ page.props.currency || "Rs." }}{{ parseFloat(getCurrentPrice(product) || 0).toFixed(2) }}
                        </span>
                        <span class="text-[10px] text-gray-500 dark:text-gray-400">
                          Purchase Price: {{ page.props.currency || "Rs." }}{{ parseFloat(product.purchase_price || 0).toFixed(2) }}
                        </span>
                      </div>
                      <span
                        v-if="isLowStock(product)"
                        class="flex-shrink-0 bg-amber-100 text-amber-700 text-[10px] font-semibold px-1.5 py-0.5 rounded-full"
                      >
                        Low
                      </span>
                    </div>
                  </div>
                </div>
              </div>

              <!-- No products message -->
              <div v-if="filteredProducts.length === 0" class="text-center py-16">
                <div class="text-5xl mb-3 text-gray-300">📭</div>
                <p class="text-gray-500">{{ $t('products.no_products') }}</p>
                <p class="text-gray-400 text-sm mt-1">Try adjusting your search or category</p>
              </div>
            </div>

            <!-- Infinite scroll status (loads more automatically on scroll, no click needed) -->
            <div
              v-if="filteredProducts.length > 0"
              class="flex items-center justify-center gap-2 pt-2 mt-1 border-t border-gray-100 dark:border-gray-700 flex-shrink-0"
            >
              <span class="text-xs text-gray-500">
                Showing {{ infiniteScrollProducts.length }} of {{ filteredProducts.length }}
                <span v-if="hasMoreProducts">· scroll for more</span>
              </span>
            </div>
          </div>

          <!-- Cart Items (right column, above Order Summary) -->
          <div class="cart-card bg-white rounded-xl shadow-md border border-gray-200 p-4 flex flex-col">
              <div class="flex justify-between items-center mb-3 flex-shrink-0">
                <h3 class="text-base font-semibold text-gray-800">
                  Cart Items ({{ form.items.length }})
                </h3>
                <div class="flex items-center gap-2">
                  <button
                    @click="showHeldBillsModal = true"
                    :disabled="heldBills.length === 0"
                    class="px-3 py-1.5 bg-amber-500 hover:bg-amber-600 disabled:bg-gray-300 disabled:cursor-not-allowed text-white text-xs rounded-[5px] transition font-medium"
                  >
                    📋 Held Bills ({{ heldBills.length }})
                  </button>
                  <button
                    v-if="form.items.length > 0"
                    @click="clearCart"
                    class="px-3 py-1.5 bg-red-600 hover:bg-red-700 text-white text-xs rounded-[5px] transition font-medium"
                  >
                    Clear Cart (F8)
                  </button>
                </div>
              </div>
              <div class="overflow-auto flex-1 min-h-0">
                <table class="w-full table-fixed">
                  <colgroup>
                    <col style="width: 18%" />
                    <col style="width: 22%" />
                    <col style="width: 35%" />
                    <col style="width: 15%" />
                    <col style="width: 10%" />
                  </colgroup>
                  <thead class="border-b-2 border-blue-600">
                    <tr>
                      <th class="px-2 py-2 text-left text-[11px] font-semibold uppercase tracking-wide text-blue-700">
                        Product
                      </th>
                      <th
                        class="px-1 py-2 text-center text-[11px] font-semibold uppercase tracking-wide text-blue-700"
                      >
                        Price
                      </th>
                      <th
                        class="px-0 py-2 text-center text-[11px] font-semibold uppercase tracking-wide text-blue-700"
                      >
                        Qty
                      </th>
                      <th
                        class="px-1 py-2 text-right text-[11px] font-semibold uppercase tracking-wide text-blue-700"
                      >
                        Total
                      </th>
                      <th
                        class="px-0 py-2 text-center text-[11px] font-semibold uppercase tracking-wide text-blue-700"
                      >
                        <span class="sr-only">Action</span>
                      </th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-gray-100">
                    <tr v-if="form.payments && form.payments.length">
                      <td colspan="5" class="bg-gray-50 px-2 py-2 text-left text-xs text-gray-600">
                        <span v-for="(p, idx) in form.payments" :key="idx" class="mr-4">
                          {{ getPaymentTypeText(p.payment_type) }}: {{ page.props.currency || '' }}{{ p.amount }}
                        </span>
                      </td>
                    </tr>
                    <template v-for="(item, index) in form.items" :key="index">
                      <tr class="text-gray-700 transition-colors hover:bg-blue-50/50">
                        <td class="px-2 py-2 align-middle">
                          <div class="flex min-w-0 flex-col items-start gap-1.5">
                            <span
                              class="w-full break-words text-xs font-semibold leading-tight text-gray-800"
                              :title="item.product_name"
                            >
                              {{ item.product_name }}
                            </span>
                            <div class="flex max-w-full flex-wrap items-center gap-1">
                              <div class="flex overflow-hidden rounded border border-gray-300">
                                <button
                                  type="button"
                                  @click="setItemDiscountType(index, 'percentage')"
                                  :class="item.discountType === 'percentage'
                                    ? 'bg-blue-600 text-white'
                                    : 'bg-white text-gray-700'"
                                  class="px-1.5 py-1 text-[10px] font-semibold"
                                  title="Percentage discount"
                                >
                                  %
                                </button>
                                <button
                                  type="button"
                                  @click="setItemDiscountType(index, 'fixed')"
                                  :class="item.discountType === 'fixed'
                                    ? 'bg-blue-600 text-white'
                                    : 'bg-white text-gray-700'"
                                  class="px-1.5 py-1 text-[10px] font-semibold"
                                  title="Fixed discount in LKR"
                                >
                                  LKR
                                </button>
                              </div>
                              <input
                                v-model.number="item.discountValue"
                                @input="updateItemDiscount(index)"
                                type="number"
                                min="0"
                                :max="item.discountType === 'percentage'
                                  ? 100
                                  : (item.discountApplied ? item.originalPrice : item.price)"
                                step="0.01"
                                class="h-7 w-16 rounded border border-gray-300 px-1 text-right text-[10px]"
                                aria-label="Item discount value"
                                placeholder="Discount"
                              />
                              <button
                                v-if="!item.discountApplied"
                                type="button"
                                @click="applyItemDiscount(index)"
                                :disabled="Number(item.discountValue) <= 0"
                                class="rounded bg-blue-50 px-1.5 py-1 text-[10px] font-semibold text-blue-700 hover:bg-blue-100 disabled:cursor-not-allowed disabled:opacity-50"
                              >
                                Apply
                              </button>
                              <button
                                v-else
                                type="button"
                                @click="removeItemDiscount(index)"
                                class="rounded bg-green-100 px-1.5 py-1 text-[10px] font-semibold text-green-800 hover:bg-green-200"
                                title="Remove item discount"
                                aria-label="Remove item discount"
                              >
                                Remove
                              </button>
                            </div>
                            <span
                              v-if="item.discountApplied"
                              class="text-[10px] font-semibold text-green-700"
                            >
                              {{ getItemDiscountLabel(item) }} off:
                              {{ page.props.currency || "Rs." }}
                              {{ ((item.originalPrice - item.price) * item.quantity).toFixed(2) }}
                            </span>
                          </div>
                        </td>
                        <td class="px-1 py-2 align-middle">
                          <div class="flex min-w-0 flex-col items-center gap-1">
                            <input
                              type="number"
                              :value="item.price"
                              @input="updatePrice(index, $event.target.value)"
                              class="h-11 w-full min-w-0 rounded-lg border border-gray-300 bg-white px-1 text-center text-base font-bold text-gray-800 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500"
                              min="0"
                              step="0.01"
                              title="Edit item price"
                              aria-label="Edit item price"
                            />
                            <span
                              v-if="item.discountApplied"
                              class="w-full truncate text-center text-[10px] text-gray-400 line-through"
                              :title="`Original price: ${item.originalPrice}`"
                            >
                              {{ (item.originalPrice || 0).toFixed(2) }}
                            </span>
                          </div>
                        </td>
                        <td class="px-0 py-2 align-middle">
                          <div class="flex items-center justify-center gap-0.5">
                            <button
                              type="button"
                              @click="updateQuantity(index, item.quantity - 1)"
                              class="inline-flex h-11 w-10 shrink-0 touch-manipulation items-center justify-center rounded-lg bg-blue-100 text-lg font-bold text-blue-700 transition hover:bg-blue-200 active:scale-95"
                              title="Decrease quantity"
                              aria-label="Decrease quantity"
                            >
                              −
                            </button>
                            <input
                              type="number"
                              :value="item.quantity"
                              @input="updateQuantityInput(index, $event.target.value)"
                              class="cart-quantity-input h-11 w-12 shrink-0 rounded-lg border border-gray-300 bg-white px-1 text-center text-base font-bold text-gray-800 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500"
                              min="0.01"
                              step="1"
                              title="Edit quantity"
                              aria-label="Edit quantity"
                            />
                            <button
                              type="button"
                              @click="updateQuantity(index, item.quantity + 1)"
                              class="inline-flex h-11 w-10 shrink-0 touch-manipulation items-center justify-center rounded-lg bg-blue-100 text-lg font-bold text-blue-700 transition hover:bg-blue-200 active:scale-95"
                              title="Increase quantity"
                              aria-label="Increase quantity"
                            >
                              +
                            </button>
                          </div>
                        </td>
                        <td class="px-1 py-2 text-right align-middle">
                          <span class="block truncate text-[10px] text-gray-500">
                            {{ page.props.currency || "Rs." }}
                          </span>
                          <span class="block whitespace-nowrap text-xs font-bold text-green-700">
                            {{ ((item.price * item.quantity) || 0).toFixed(2) }}
                          </span>
                        </td>
                        <td class="px-0 py-2 text-center align-middle">
                          <button
                            type="button"
                            @click="removeItem(index)"
                            class="inline-flex h-10 w-10 touch-manipulation items-center justify-center rounded-lg text-red-600 transition hover:bg-red-50 hover:text-red-700 active:scale-95"
                            title="Remove item"
                            aria-label="Remove item"
                          >
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 7h16M10 11v6m4-6v6M5 7l1 14h12l1-14M9 7V4h6v3" />
                            </svg>
                          </button>
                        </td>
                      </tr>
                    </template>
                    <tr v-if="form.items.length === 0">
                      <td colspan="5" class="px-4 py-8 text-center text-gray-500">
                        No items in cart - Scan barcode or select product to add
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
          </div>

          <!-- RIGHT: Order Summary / Payment Panel -->
          <div class="order-summary-card bg-white rounded-xl shadow-md border border-gray-200 p-3.5">
              <h3 class="text-base font-bold text-gray-800 mb-3 pb-2 border-b border-gray-100">Bill Summary</h3>

              <!-- Calculations -->
              <div class="space-y-2.5">
                <div class="flex justify-between text-black text-base font-bold">
                  <span>Sub Total:</span>

                  <span class="font-semibold"
                    >({{ page.props.currency || "Rs." }})
                    {{ (originalTotal||0).toFixed(2) }}</span
                  >
                </div>

                <div
                  v-if="totalProductDiscount > 0"
                  class="flex justify-between text-green-400"
                >
                  <span>Product Discounts:</span>
                  <span class="font-semibold"
                    >- ({{ page.props.currency || "Rs." }})
                    {{ (totalProductDiscount||0).toFixed(2) }}</span
                  >
                </div>

                <div class="-mx-1 rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-sm text-blue-800 shadow-sm">
                  <div class="flex justify-between">
                    <span class="font-bold">Total Product Cost:</span>
                    <span class="font-bold"
                      >({{ page.props.currency || "Rs." }})
                      {{ (totalProductCost||0).toFixed(2) }}</span
                    >
                  </div>
                  <div class="mt-1 flex justify-between border-t border-blue-200 pt-1">
                    <span class="font-bold">Profit:</span>
                    <span class="font-bold"
                      >({{ page.props.currency || "Rs." }})
                      {{ (expectedProfit||0).toFixed(2) }}</span
                    >
                  </div>
                </div>

                <div class="flex items-center justify-between gap-3">
                  <div>
                    <label class="text-xs font-medium text-gray-400">Custom Discount</label>
                    <div class="mt-1 flex rounded-lg border border-gray-300 overflow-hidden">
                      <button
                        type="button"
                        @click="customDiscountType = 'percentage'"
                        :class="customDiscountType === 'percentage'
                          ? 'bg-blue-600 text-white'
                          : 'bg-white text-gray-700'"
                        class="px-2 py-1 text-xs font-semibold"
                      >
                        %
                      </button>
                      <button
                        type="button"
                        @click="customDiscountType = 'fixed'"
                        :class="customDiscountType === 'fixed'
                          ? 'bg-blue-600 text-white'
                          : 'bg-white text-gray-700'"
                        class="px-2 py-1 text-xs font-semibold"
                      >
                        {{ page.props.currency || "Rs." }}
                      </button>
                    </div>
                  </div>
                  <input
                    type="number"
                    v-model.number="customDiscountValue"
                    min="0"
                    :max="customDiscountType === 'percentage' ? 100 : totalAmount"
                    step="0.01"
                    class="w-[100px] px-3 py-1.5 text-black rounded-lg focus:ring-2 focus:ring-blue-500 border border-gray-300 text-right"
                    placeholder="0.00"
                  />
                </div>

                <div class="pt-2.5 border-t-2 border-gray-200">
                  <div class="flex justify-between text-gray-800 text-lg font-bold">
                    <span>Net Amount:</span>
                    <span class="text-blue-400"
                      >({{ page.props.currency || "Rs." }})
                      {{ (netAmount||0).toFixed(2) }}</span
                    >
                  </div>
                </div>

                <!-- Multiple Payments List -->
                <div v-if="form.payments.length > 0" class="bg-gray-200 rounded-lg p-2">
                  <div class="flex justify-between items-center mb-1.5">
                    <h4 class="text-xs font-semibold text-black">Payments</h4>
                    <span class="text-xs text-black-400"
                      >{{ form.payments.length }} method(s)</span
                    >
                  </div>
                  <div class="space-y-1.5">
                    <div
                      v-for="(payment, index) in form.payments"
                      :key="index"
                      class="flex justify-between items-center text-xs bg-gray-600 rounded px-2.5 py-1.5"
                    >
                      <div>
                        <span class="font-medium text-white">{{
                          getPaymentTypeText(payment.payment_type)
                        }}</span>
                      </div>
                      <div class="flex items-center gap-2">
                        <span class="text-white font-semibold"
                          >({{ page.props.currency || "Rs." }})
                          {{ parseFloat(payment.amount||0).toFixed(2) }}</span
                        >
                        <button
                          @click="removePayment(index)"
                          class="text-red-400 hover:text-red-300"
                        >
                          ✕
                        </button>
                      </div>
                    </div>
                  </div>
                  <div
                    class="mt-1.5 pt-1.5 border-t border-gray-600 flex justify-between text-xs"
                  >
                    <span class="text-black">Total Paid:</span>
                    <span class="text-black font-semibold"
                      >({{ page.props.currency || "Rs." }})
                      {{ (totalPaid||0).toFixed(2) }}</span
                    >
                  </div>
                </div>

                <div class="pt-2.5 border-t border-gray-700">
                  <div
                    v-if="change > 0"
                    class="flex justify-between text-base font-semibold text-blue-400"
                  >
                    <span>Change:</span>
                    <span
                      >({{ page.props.currency || "Rs." }}) {{ (change||0).toFixed(2) }}</span
                    >
                  </div>
                  <div
                    v-else
                    class="flex justify-between text-base font-semibold"
                    :class="{
                      'text-red-600': balance > 0,
                      'text-blue-600': balance <= 0,
                    }"
                  >
                    <span>{{ balance > 0 ? "Balance Due:" : "Change:" }}</span>
                    <span
                      >({{ page.props.currency || "Rs." }})
                      {{ Math.abs(balance||0).toFixed(2) }}</span
                    >
                  </div>
                </div>
              </div>

              <!-- Payment + Submit Buttons (side by side) -->
              <div class="mt-3 flex gap-2.5">
                <button
                  @click="holdBill"
                  :disabled="form.items.length === 0"
                  class="flex-1 bg-amber-500 hover:bg-amber-600 disabled:bg-amber-200 disabled:cursor-not-allowed text-white font-bold py-3 px-3 rounded-xl transition-all duration-150 text-sm shadow-md hover:shadow-lg active:scale-[0.98]"
                >
                  ⏸️ Hold Bill
                </button>

                <button
                  @click="openPaymentModal"
                  :disabled="form.items.length === 0"
                  class="flex-1 bg-blue-600 hover:bg-blue-700 disabled:bg-blue-200 disabled:cursor-not-allowed text-white font-bold py-3 px-3 rounded-xl transition-all duration-150 text-sm shadow-md hover:shadow-lg active:scale-[0.98]"
                >
                  💳 Add Payment
                </button>

                <button
                  @click="submitSale"
                  :disabled="
                    form.items.length === 0 || form.payments.length === 0 || form.processing
                  "
                  class="flex-1 bg-green-600 hover:bg-green-700 disabled:bg-gray-300 disabled:cursor-not-allowed text-white font-bold py-3 px-3 rounded-xl transition-all duration-150 text-sm shadow-md hover:shadow-lg active:scale-[0.98]"
                >
                  <span v-if="form.processing">⏳ Processing...</span>
                  <span v-else>✅ Complete Sales (F9)</span>
                </button>
              </div>

              <!-- Quick Actions -->
          </div>
        </div>
      </div>
    </div>

    <!-- Barcode Match Selection Modal -->
    <Modal :show="showBarcodeProductModal" @close="closeBarcodeProductModal" max-width="lg">
      <div class="bg-white p-5 sm:p-6">
        <div class="mb-4 flex items-start justify-between gap-4">
          <div>
            <h2 class="text-xl font-bold text-gray-900">Select Product</h2>
            <p class="mt-1 text-sm text-gray-600">
              Barcode <span class="font-mono font-semibold">{{ scannedBarcode }}</span>
              matches multiple products. Choose one to add to the sale.
            </p>
          </div>
          <button
            type="button"
            @click="closeBarcodeProductModal"
            class="rounded-md p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-700"
            aria-label="Close"
          >
            ✕
          </button>
        </div>

        <div class="max-h-[60vh] space-y-2 overflow-y-auto">
          <div
            v-for="product in barcodeMatchedProducts"
            :key="product.id"
            class="flex flex-col gap-3 rounded-lg border border-gray-200 p-3 sm:flex-row sm:items-center sm:justify-between"
          >
            <div class="min-w-0">
              <p class="truncate font-semibold text-gray-900">{{ product.name }}</p>
              <p class="mt-1 text-xs text-gray-500">
                {{ product.category?.name || "No category" }}
                <span v-if="product.salesUnit"> · {{ product.salesUnit.name }}</span>
              </p>
              <p class="mt-1 text-sm text-gray-700">
                Price: {{ page.props.currency || "Rs." }} {{ Number(getCurrentPrice(product) || 0).toFixed(2) }}
                <span class="mx-1 text-gray-300">|</span>
                Stock: {{ Number(product.shop_quantity_in_sales_unit ?? product.shop_quantity ?? 0) }}
              </p>
            </div>
            <button
              type="button"
              @click="selectBarcodeProduct(product)"
              class="shrink-0 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-blue-700"
            >
              Select
            </button>
          </div>
        </div>

        <div class="mt-5 flex justify-end">
          <button
            type="button"
            @click="closeBarcodeProductModal"
            class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
          >
            Cancel
          </button>
        </div>
      </div>
    </Modal>

    <!-- Product Selection Modal -->
    <Modal :show="showProductModal" @close="closeProductModal" max-width="full">
      <div class="bg-white h-screen flex flex-col">
        <!-- Modal Header -->
        <div class="bg-white border-b border-gray-200 px-4 sm:px-6 lg:px-8 py-4 flex-shrink-0">
          <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3">
            <div>
              <h2 class="text-xl sm:text-2xl font-bold text-gray-900">Browse Products</h2>
              <p class="text-gray-500 text-sm mt-1">
                {{ $t('sales.click_to_add') }} • <span class="font-medium text-gray-700">{{ form.items.length }} {{ $t('sales.items_in_cart') }}</span>
              </p>
            </div>
            <button
              @click="closeProductModal"
              class="px-6 py-2.5 bg-gray-900 hover:bg-gray-800 text-white font-semibold rounded-lg transition-all shadow-sm"
            >
              {{ $t('common.done') }}
            </button>
          </div>
        </div>

        <!-- Filters -->
        <div class="px-4 sm:px-6 lg:px-8 py-3 bg-white border-b border-gray-100 flex-shrink-0">
          <div class="flex flex-wrap items-end gap-2 lg:gap-3">
            <!-- Search Input -->
            <div class="flex-1 min-w-[200px]">
              <input
                type="text"
                v-model="productFilters.search"
                @input="filterProducts"
                placeholder="Search products by name or search code..."
                class="w-full px-3 py-2 bg-gray-50 text-gray-800 border border-gray-200 rounded-lg focus:ring-2 focus:ring-gray-300 focus:border-gray-400 focus:bg-white transition-all text-sm"
              />
            </div>
            <div class="w-[120px] lg:w-[140px]">
              <select
                v-model="productFilters.brand_id"
                @change="filterProducts"
                class="w-full px-2 py-2 bg-gray-50 text-gray-800 border border-gray-200 rounded-lg focus:ring-2 focus:ring-gray-300 focus:border-gray-400 text-sm"
              >
                <option value="">All Brands</option>
                <option v-for="brand in brands" :key="brand.id" :value="brand.id">
                  {{ brand.name }}
                </option>
              </select>
            </div>
            <div class="w-[120px] lg:w-[140px]">
              <select
                v-model="productFilters.category_id"
                @change="filterProducts"
                class="w-full px-2 py-2 bg-gray-50 text-gray-800 border border-gray-200 rounded-lg focus:ring-2 focus:ring-gray-300 focus:border-gray-400 text-sm"
              >
                <option value="">All Categories</option>
                <option
                  v-for="category in categories"
                  :key="category.id"
                  :value="category.id"
                >
                  {{ category.name }}
                </option>
              </select>
            </div>
            <div class="w-[120px] lg:w-[140px]">
              <select
                v-model="productFilters.type_id"
                @change="filterProducts"
                class="w-full px-2 py-2 bg-gray-50 text-gray-800 border border-gray-200 rounded-lg focus:ring-2 focus:ring-gray-300 focus:border-gray-400 text-sm"
              >
                <option value="">All Types</option>
                <option v-for="type in types" :key="type.id" :value="type.id">
                  {{ type.name }}
                </option>
              </select>
            </div>
            <div class="w-[120px] lg:w-[140px]">
              <select
                v-model="productFilters.discount_id"
                @change="filterProducts"
                class="w-full px-2 py-2 bg-gray-50 text-gray-800 border border-gray-200 rounded-lg focus:ring-2 focus:ring-gray-300 focus:border-gray-400 text-sm"
              >
                <option value="">All Discounts</option>
                <option
                  v-for="discount in discounts"
                  :key="discount.id"
                  :value="discount.id"
                >
                  {{ discount.name }} ({{ discount.percentage }}%)
                </option>
              </select>
            </div>
            <!-- Stock Filter Buttons -->
            <div class="flex items-center gap-1">
              <button
                @click="() => { productFilters.stock_filter = ''; filterProducts(); }"
                :class="productFilters.stock_filter === '' ? 'bg-gray-900 text-white' : 'bg-white text-gray-700'"
                class="px-2.5 py-2 text-sm rounded-lg border border-gray-200 font-medium transition-all"
              >
                All
              </button>
              <button
                @click="() => { productFilters.stock_filter = 'low'; filterProducts(); }"
                :class="productFilters.stock_filter === 'low' ? 'bg-gray-900 text-white' : 'bg-white text-gray-700'"
                class="px-2.5 py-2 text-sm rounded-lg border border-gray-200 font-medium transition-all"
              >
                Low
              </button>
              <button
                @click="() => { productFilters.stock_filter = 'out'; filterProducts(); }"
                :class="productFilters.stock_filter === 'out' ? 'bg-gray-900 text-white' : 'bg-white text-gray-700'"
                class="px-2.5 py-2 text-sm rounded-lg border border-gray-200 font-medium transition-all"
              >
                Out
              </button>
            </div>
            <button
              @click="clearFilters"
              class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm rounded-lg transition font-medium border border-gray-200"
            >
              Clear
            </button>
          </div>
        </div>

        <!-- Products Grid -->
        <div class="flex-1 overflow-y-auto px-4 sm:px-6 lg:px-8 py-6 bg-white">
          <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 2xl:grid-cols-8 gap-4">
            <div
              v-for="product in paginatedProducts"
              :key="product.id"
              @click="addToCart(product)"
              class="bg-white border border-gray-100 rounded-xl overflow-hidden transition-all relative hover:shadow-lg hover:border-gray-300 cursor-pointer group"
              :class="{
                'ring-2 ring-gray-900 shadow-lg border-gray-900':
                  isProductInCart(product.id),
              }"
            >
              <!-- Out of Stock / Low Stock Badges -->
              <div
                v-if="isLowStock(product)"
                class="absolute top-2 left-2 bg-gray-700 text-white text-xs font-semibold px-2.5 py-1 rounded-full z-10"
              >
                Low Stock
              </div>
              <!-- Added to Cart Badge -->
              <div
                v-if="isProductInCart(product.id)"
                class="absolute top-2 right-2 bg-gray-900 text-white text-xs font-bold px-2.5 py-1 rounded-full z-10"
              >
                {{ getProductCartQuantity(product.id) }}
              </div>
              <div
                class="aspect-square bg-gray-50 flex items-center justify-center overflow-hidden group-hover:bg-gray-100 transition-colors"
              >
                <img
                  v-if="product.image"
                  :src="'/storage/' + product.image"
                  :alt="product.name"
                  class="w-full h-full object-cover"
                  @error="$event.target.src = '/storage/products/default.png'"
                />
                <span v-else class="text-5xl text-gray-300">📦</span>
              </div>
              <div class="p-3">
                <h3
                  class="text-gray-900 font-semibold text-sm mb-2 truncate"
                  :title="product.name"
                >
                  {{ product.name }}
                </h3>
                <div class="space-y-1 text-xs text-gray-600">
                  <div class="flex justify-between">
                    <span>Retail:</span>
                    <span class="font-semibold text-gray-900"
                      >({{ page.props.currency || "Rs." }})
                      {{ parseFloat(product.retail_price||0).toFixed(2) }}</span
                    >
                  </div>
                  <div class="flex justify-between">
                    <span>Wholesale:</span>
                    <span class="font-semibold text-gray-700"
                      >({{ page.props.currency || "Rs." }})
                      {{ parseFloat(product.wholesale_price||0).toFixed(2) }}</span
                    >
                  </div>
                  <div class="flex justify-between">
                    <span>Cost Price:</span>
                    <span class="font-semibold text-gray-700"
                      >({{ page.props.currency || "Rs." }})
                      {{ parseFloat(product.purchase_price || 0).toFixed(2) }}</span
                    >
                  </div>
                  <div class="flex justify-between mt-2 pt-2 border-t border-gray-100">
                    <span>Stock:</span>
                    <span
                      class="font-semibold"
                      :class="
                        isLowStock(product)
                          ? 'text-gray-500'
                          : product.shop_quantity_in_sales_unit > 10
                          ? 'text-gray-900'
                          : 'text-gray-600'
                      "
                    >
                      {{ product.shop_quantity_in_sales_unit }}
                      <span v-if="isLowStock(product)" class="text-[10px]"> (Low)</span>
                    </span>
                  </div>
                </div>

                <!-- Quantity Input -->
                <!-- <div class="mt-3 pt-3 border-t border-gray-100">
                  <div class="flex items-center gap-2">
                    <input
                      type="number"
                      v-model.number="productQuantities[product.id]"
                      min="1"
                      class="flex-1 px-2 py-1.5 bg-gray-50 text-gray-800 border border-gray-200 text-center rounded-lg text-sm focus:ring-2 focus:ring-gray-300 focus:border-gray-400 focus:bg-white"
                      @click.stop
                    />
                    <button
                      @click.stop="addToCart(product)"
                      class="px-3 py-1.5 bg-gray-900 hover:bg-gray-800 text-white rounded-lg text-sm font-medium transition-colors"
                    >
                      Add
                    </button>
                  </div>
                </div> -->
              </div>
            </div>
          </div>

          <!-- No products message -->
          <div v-if="filteredProducts.length === 0" class="text-center py-16">
            <div class="text-6xl mb-4 text-gray-300">📭</div>
            <p class="text-gray-500 text-lg">{{ $t('products.no_products') }}</p>
            <p class="text-gray-400 text-sm mt-1">Try adjusting your filters</p>
          </div>
        </div>

        <!-- Pagination -->
        <div
          v-if="filteredProducts.length > 0"
          class="px-4 sm:px-6 lg:px-8 py-4 bg-white border-t border-gray-100 flex-shrink-0"
        >
          <div class="flex flex-col sm:flex-row justify-between items-center gap-3">
            <div class="text-gray-500 text-sm">
              {{ $t('common.showing') }} <span class="font-medium text-gray-700">{{ startIndex + 1 }}</span> {{ $t('common.to') }}
              <span class="font-medium text-gray-700">{{ Math.min(endIndex, filteredProducts.length) }}</span> {{ $t('common.of') }}
              <span class="font-medium text-gray-700">{{ filteredProducts.length }}</span> {{ $t('products.title') }}
            </div>
            <div class="flex items-center gap-2">
              <button
                @click="prevPage"
                :disabled="currentPage === 1"
                class="px-4 py-2 bg-gray-100 hover:bg-gray-200 disabled:bg-gray-50 disabled:text-gray-300 disabled:cursor-not-allowed text-gray-700 rounded-lg transition font-medium text-sm"
              >
                ← Previous
              </button>
              <div
                class="flex items-center px-4 py-2 bg-gray-50 border border-gray-200 text-gray-700 rounded-lg"
              >
                <span class="font-medium text-sm">{{ currentPage }} / {{ totalPages }}</span>
              </div>
              <button
                @click="nextPage"
                :disabled="currentPage === totalPages"
                class="px-4 py-2 bg-gray-900 hover:bg-gray-800 disabled:bg-gray-100 disabled:text-gray-300 disabled:cursor-not-allowed text-white rounded-lg transition font-medium text-sm"
              >
                Next →
              </button>
            </div>
          </div>
        </div>
      </div>
    </Modal>

    <!-- Payment Modal -->
    <Modal
      :show="showPaymentModal"
      @close="() => (showPaymentModal = false)"
      max-width="md"
    >
      <div class="p-8 bg-white">
        <div class="mb-6">
          <h2 class="text-2xl font-bold text-gray-800 mb-2">Add Payment Method</h2>
          <p class="text-gray-600 text-sm">
            Remaining:
            <span class="text-red-600 font-semibold"
              >({{ page.props.currency || "Rs." }})
              {{ balance > 0 ? balance.toFixed(2) : "0.00" }}</span
            >
          </p>
        </div>

        <div class="space-y-4">
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-2">Payment Method</label>
            <div class="grid gap-2" :class="form.customer_id ? 'grid-cols-3' : 'grid-cols-2'">
              <button
                ref="cashPaymentButton"
                type="button"
                @click="selectPaymentMethod(0)"
                @keydown.enter.prevent.stop="selectPaymentMethod(0)"
                @keydown.space.prevent.stop="selectPaymentMethod(0)"
                :class="[
                  'px-4 py-2.5 rounded-[5px] text-sm font-semibold transition border',
                  paymentMethod === 0
                    ? 'bg-green-600 border-green-600 text-white'
                    : 'bg-white border-gray-300 text-gray-700 hover:bg-gray-50'
                ]"
              >
                Cash
              </button>
              <button
                type="button"
                @click="selectPaymentMethod(1)"
                @keydown.enter.prevent.stop="selectPaymentMethod(1)"
                @keydown.space.prevent.stop="selectPaymentMethod(1)"
                :class="[
                  'px-4 py-2.5 rounded-[5px] text-sm font-semibold transition border',
                  paymentMethod === 1
                    ? 'bg-blue-600 border-blue-600 text-white'
                    : 'bg-white border-gray-300 text-gray-700 hover:bg-gray-50'
                ]"
              >
                Card
              </button>
              <button
                v-if="form.customer_id"
                type="button"
                @click="selectPaymentMethod(2)"
                @keydown.enter.prevent.stop="selectPaymentMethod(2)"
                @keydown.space.prevent.stop="selectPaymentMethod(2)"
                :class="[
                  'px-4 py-2.5 rounded-[5px] text-sm font-semibold transition border',
                  paymentMethod === 2
                    ? 'bg-orange-600 border-orange-600 text-white'
                    : 'bg-white border-gray-300 text-gray-700 hover:bg-orange-50'
                ]"
              >
                Credit
              </button>
            </div>
          </div>

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-2"
              >Amount ({{ page.props.currency || "Rs." }})</label
            >
            <input
              ref="paymentAmountField"
              type="text"
              :value="paymentAmount"
              @input="onPaymentAmountInput"
              @keydown.enter.prevent="addPayment"
              @keydown.tab="finalizePaymentAmount"
              inputmode="decimal"
              class="w-full px-4 py-3 bg-white text-gray-800 border border-gray-300 rounded-[5px] focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-lg"
              placeholder="0.00"
            />
          </div>

          <div>
            <div class="grid grid-cols-3 sm:grid-cols-6 gap-2">
              <button
                v-for="value in [100, 500, 1000, 2000, 5000, 10000]"
                :key="value"
                type="button"
                tabindex="-1"
                @click="addQuickAmount(value)"
                class="py-2 rounded-[5px] border border-gray-300 bg-gray-50 text-gray-700 text-sm font-semibold hover:bg-gray-100 transition"
              >
                {{ value }}
              </button>
            </div>
          </div>

          <div>
            <div class="grid grid-cols-3 gap-2">
              <button
                v-for="digit in ['1','2','3','4','5','6','7','8','9','C','0','←']"
                :key="digit"
                type="button"
                tabindex="-1"
                @click="handleKeypadPress(digit)"
                :class="[
                  'py-3 rounded-[5px] font-bold transition',
                  digit === 'C'
                    ? 'bg-red-500 hover:bg-red-600 text-white'
                    : digit === '←'
                    ? 'bg-amber-500 hover:bg-amber-600 text-white'
                    : 'bg-gray-800 hover:bg-gray-900 text-white'
                ]"
              >
                {{ digit }}
              </button>
            </div>
          </div>
        </div>

        <div class="flex gap-3 mt-6">
          <button
            @click="addPayment"
            class="flex-1 px-6 py-3 bg-green-600 hover:bg-green-700 text-white font-semibold rounded-[5px] transition"
          >
            Add Payment
          </button>
          <button
            @click="showPaymentModal = false"
            class="flex-1 px-6 py-3 bg-gray-600 hover:bg-gray-700 text-white font-semibold rounded-[5px] transition"
          >
            {{ $t('common.close') }}
          </button>
        </div>
      </div>
    </Modal>

    <!-- Held Bills Modal -->
    <Modal :show="showHeldBillsModal" @close="() => (showHeldBillsModal = false)" max-width="lg">
      <div class="p-6 bg-white">
        <div class="flex items-center justify-between mb-4">
          <h2 class="text-xl font-bold text-gray-800">📋 Held Bills</h2>
          <button
            @click="showHeldBillsModal = false"
            class="text-gray-400 hover:text-gray-600 text-xl leading-none"
          >
            ✕
          </button>
        </div>

        <div v-if="heldBills.length === 0" class="text-center py-10 text-gray-500">
          No held bills.
        </div>

        <div v-else class="space-y-3 max-h-[60vh] overflow-y-auto">
          <div
            v-for="bill in heldBills"
            :key="bill.id"
            class="border border-gray-200 rounded-xl p-3.5 flex items-center justify-between gap-3"
          >
            <div>
              <div class="font-semibold text-gray-800">
                {{ bill.customer_name }}
                <span class="text-xs font-normal text-gray-400">· {{ bill.customer_type }}</span>
              </div>
              <div class="text-xs text-gray-500 mt-0.5">
                {{ bill.items.length }} item(s) · Held at {{ formatHeldTime(bill.held_at) }}
              </div>
            </div>
            <div class="flex items-center gap-3">
              <span class="font-bold text-blue-700 text-sm">
                {{ page.props.currency || "Rs." }} {{ (bill.total || 0).toFixed(2) }}
              </span>
              <button
                @click="resumeHeldBill(bill)"
                class="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold rounded-[5px] transition"
              >
                Resume
              </button>
              <button
                @click="deleteHeldBill(bill)"
                class="px-3 py-1.5 bg-red-100 hover:bg-red-200 text-red-700 text-xs font-semibold rounded-[5px] transition"
              >
                Discard
              </button>
            </div>
          </div>
        </div>
      </div>
    </Modal>

    <!-- Success Modal -->
    <Modal :show="showSuccessModal" @close="closeModal" max-width="md">
      <div class="p-8 bg-white">
        <div class="text-center">
          <div
            class="mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-black mb-4"
          >
            <svg
              class="h-12 w-12 text-white"
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            >
              <path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="3"
                d="M5 13l4 4L19 7"
              ></path>
            </svg>
          </div>
          <h2 class="text-3xl font-bold text-gray-900 mb-2">Payment Successful!</h2>
          <p class="text-gray-600 mb-6">Order Payment is Successful!</p>
          <p class="text-sm text-gray-500 mb-6">
            Invoice: <span class="font-semibold">{{ completedInvoice }}</span>
          </p>

          <div class="flex gap-3 justify-center">
            <button
              ref="printReceiptButton"
              type="button"
              @click="printAndClose"
              @keydown.enter.prevent.stop="printAndClose"
              class="px-8 py-3 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg transition shadow-lg"
            >
              PRINT RECEIPT
            </button>
            <button
              @click="closeModal"
              class="px-8 py-3 bg-red-600 hover:bg-red-700 text-white font-semibold rounded-lg transition shadow-lg"
            >
              {{ $t('common.close') }}
            </button>
          </div>
        </div>
      </div>
    </Modal>

    <Modal :show="showClosingModal" @close="() => (showClosingModal = false)" max-width="2xl">
      <div class="max-h-[90vh] overflow-y-auto bg-white p-8">
        <h2 class="text-2xl font-bold text-gray-800">Close Cash Drawer</h2>
        <p class="mt-1 text-sm text-gray-500">
          Expected balance is calculated as opening + sales - cash expenses.
        </p>

        <div class="mt-4 space-y-2 rounded-lg bg-gray-50 p-4 text-sm">
          <div class="flex justify-between text-gray-700">
            <span>Opening Balance</span>
            <span class="font-semibold">
              {{ page.props.currency || 'Rs.' }} {{ Number(cashDrawerSummary.opening_balance || 0).toFixed(2) }}
            </span>
          </div>
          <div class="flex justify-between text-gray-700">
            <span>Cash Sales</span>
            <span class="font-semibold">
              {{ page.props.currency || 'Rs.' }} {{ Number(cashDrawerSummary.cash_sales || 0).toFixed(2) }}
            </span>
          </div>
          <div class="flex justify-between text-gray-700">
            <span>Card Sales</span>
            <span class="font-semibold">
              {{ page.props.currency || 'Rs.' }} {{ Number(cashDrawerSummary.card_sales || 0).toFixed(2) }}
            </span>
          </div>
          <div class="flex justify-between text-gray-700">
            <span>Customer Credit</span>
            <span class="font-semibold">
              {{ page.props.currency || 'Rs.' }} {{ Number(cashDrawerSummary.customer_credit || 0).toFixed(2) }}
            </span>
          </div>
          <div class="flex justify-between text-gray-700">
            <span>Cash Expenses</span>
            <span class="font-semibold">
              {{ page.props.currency || 'Rs.' }} {{ Number(cashDrawerSummary.cash_expenses || 0).toFixed(2) }}
            </span>
          </div>
          <div class="flex justify-between border-t border-gray-200 pt-2 text-gray-800">
            <span>Expected Cash Balance</span>
            <span class="font-semibold">
              {{ page.props.currency || 'Rs.' }} {{ Number(cashDrawerSummary.expected_balance || 0).toFixed(2) }}
            </span>
          </div>
        </div>

        <p class="mb-2 mt-4 text-sm font-medium text-gray-700">Count the cash in the drawer</p>
        <div class="grid grid-cols-2 gap-3">
          <label
            v-for="denomination in denominations"
            :key="denomination"
            class="text-sm font-medium text-gray-700"
          >
            {{ page.props.currency || 'Rs.' }} {{ denomination }}
            <input
              v-model.number="closingForm.closing_denominations[denomination]"
              type="number"
              min="0"
              step="1"
              :aria-label="`Closing count for ${denomination}`"
              class="mt-1 w-full rounded-[5px] border border-gray-300 bg-white px-3 py-2 text-gray-800 focus:border-blue-500 focus:ring-2 focus:ring-blue-500"
            />
            <span
              v-if="closingForm.errors[`closing_denominations.${denomination}`]"
              class="mt-1 block text-xs text-red-500"
            >
              {{ closingForm.errors[`closing_denominations.${denomination}`] }}
            </span>
          </label>
        </div>
        <p v-if="closingForm.errors.closing_denominations" class="mt-2 text-sm text-red-500">
          {{ closingForm.errors.closing_denominations }}
        </p>
        <div class="mt-4 flex justify-between rounded-lg bg-gray-50 p-3 font-semibold text-gray-800">
          <span>Closing Balance</span>
          <span>{{ page.props.currency || 'Rs.' }} {{ closingTotal.toFixed(2) }}</span>
        </div>

        <div class="mt-6 flex gap-3">
          <button
            @click="showClosingModal = false"
            class="flex-1 rounded-[5px] bg-gray-600 px-4 py-2.5 font-semibold text-white transition hover:bg-gray-700"
          >
            {{ $t('common.cancel') }}
          </button>
          <button
            @click="submitClosingBalance"
            :disabled="closingForm.processing"
            class="flex-1 rounded-[5px] bg-amber-500 px-4 py-2.5 font-semibold text-white transition hover:bg-amber-600 disabled:opacity-60"
          >
            {{ closingForm.processing ? 'Saving...' : 'Save Closing Balance' }}
          </button>
        </div>
      </div>
    </Modal>

    <!-- Print Receipt (Hidden) -->
    <div id="printReceipt" class="hidden">
      <div class="p-4 mx-auto" :style="{ width: billWidth, fontFamily: 'monospace' }">
        <div class="text-center mb-2">
          <div style="margin-bottom: 6px">
            <img
              :src="'/images/logo.png'"
              alt="logo"
              style="max-height: 80px; max-width: 100%; object-fit: contain"
            />
          </div>
          <h1 class="text-xl font-bold">{{ bill.company_name || "RECEIPT" }}</h1>
          <p class="text-sm">Invoice: {{ completedInvoice }}</p>
          <p class="text-sm">Date: {{ completedSaleDate }}</p>
        </div>
        <hr class="my-2 border-black" />
        <div class="mb-2 text-sm">
          <p><strong>Customer:</strong> {{ completedCustomer }}</p>
          <p>
            <strong>Payments:</strong>
            <span v-for="(payment, index) in completedPayments" :key="index">
              {{ index > 0 ? ", " : "" }}
              {{ getPaymentTypeText(payment.payment_type) }}:
              {{ page.props.currency || "Rs." }}{{ payment.amount }}
            </span>
          </p>
          <p v-if="bill.address">{{ bill.address }}</p>
          <p v-if="bill.mobile_1 || bill.mobile_2">
            Tel: {{ [bill.mobile_1, bill.mobile_2].filter(Boolean).join(" / ") }}
          </p>
          <p v-if="bill.email">{{ bill.email }}</p>
          <p v-if="bill.website_url">{{ bill.website_url }}</p>
        </div>
        <hr class="my-2 border-black" />
        <table class="w-full text-sm">
          <thead>
            <tr class="border-b border-black">
              <th class="text-left py-1">Item</th>
              <th class="text-center py-1">Qty</th>
              <th class="text-right py-1">Price</th>
              <th class="text-right py-1">Total</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in completedItems" :key="item.product_id">
              <td class="text-left py-1">
                {{ item.product_name }}
                <div
                  v-if="Number(item.product_discount_amount) > 0"
                  class="text-xs text-green-700"
                >
                  {{ getItemDiscountLabel(item) }} off:
                  - {{ page.props.currency || "Rs." }}
                  {{ Number(item.product_discount_amount).toFixed(2) }}
                </div>
              </td>
<td class="item-qty">${item.quantity} ${item.sale_unit || 'N/A'}</td>
              <td class="text-right py-1">{{ (item.price||0).toFixed(2) }}</td>
              <td class="text-right py-1">
                {{ ((item.price * item.quantity)||0).toFixed(2) }}
              </td>
            </tr>
          </tbody>
        </table>
        <hr class="my-2 border-black" />
        <div class="text-sm space-y-1">
          <div class="flex justify-between">
            <span>Subtotal:</span>
            <span>({{ page.props.currency || "Rs." }}) {{ completedTotal }}</span>
          </div>
          <div
            v-if="parseFloat(completedProductDiscount) > 0"
            class="flex justify-between text-green-600"
          >
            <span>Product Discounts:</span>
            <span
              >- ({{ page.props.currency || "Rs." }}) {{ completedProductDiscount }}</span
            >
          </div>
          <div v-if="parseFloat(completedDiscount) > 0" class="flex justify-between">
            <span>Custom Discount:</span>
            <span>- ({{ page.props.currency || "Rs." }}) {{ completedDiscount }}</span>
          </div>
          <div
            class="flex justify-between font-bold text-base pt-2 border-t border-black"
          >
            <span>Net Total:</span>
            <span>({{ page.props.currency || "Rs." }}) {{ completedNetAmount }}</span>
          </div>
          <div class="flex justify-between">
            <span>Paid:</span>
            <span>({{ page.props.currency || "Rs." }}) {{ completedPaid }}</span>
          </div>
          <template v-for="paymentType in [0, 1]" :key="paymentType">
            <div
              v-if="getCompletedPaymentAmount(paymentType) > 0"
              class="flex justify-between"
            >
              <span>{{ getPaymentTypeText(paymentType) }} Paid:</span>
              <span>
                {{ page.props.currency || "Rs." }}
                {{ getCompletedPaymentAmount(paymentType).toFixed(2) }}
              </span>
            </div>
          </template>
          <div class="flex justify-between font-bold">
            <span>{{
              parseFloat(completedBalance) > 0 ? "Balance Due:" : "Change:"
            }}</span>
            <span
              >({{ page.props.currency || "Rs." }})
              {{( Math.abs(parseFloat(completedBalance))||0).toFixed(2) }}</span
            >
          </div>
          <!-- <div class="flex justify-between font-bold mt-2 bg-green-100 text-green-800 rounded px-2 py-1">
            <span>Profit:</span>
            <span>({{ page.props.currency || "Rs." }}) {{ completedItems.reduce((sum, item) => sum + ((item.market_price || 0) - (item.price || 0)) * item.quantity, 0).toFixed(2) }}</span>
          </div> -->
          <div class="flex justify-between mt-1">
            <span>Items:</span>
            <span>{{ completedItems.reduce((sum, item) => sum + item.quantity, 0) }}</span>
          </div>
        </div>
        <hr class="my-4 border-black" />
        <p class="text-center text-xs">
          {{ bill.footer_description || "Thank you for your business - POS System" }}
        </p>
      </div>
    </div>

    <!-- Customer Credit History Modal -->
    <Modal :show="showCustomerCreditModal" @close="showCustomerCreditModal = false" max-width="lg">
      <div v-if="selectedCustomer" class="p-6 bg-white">
        <div class="flex items-start justify-between gap-4 mb-5">
          <div>
            <h2 class="text-xl font-bold text-gray-900">{{ selectedCustomer.name }}</h2>
            <p class="text-sm text-gray-500">{{ selectedCustomer.phone_number || "No phone number" }}</p>
          </div>
          <button
            type="button"
            @click="showCustomerCreditModal = false"
            class="text-gray-400 hover:text-gray-700 text-xl"
            aria-label="Close"
          >
            ✕
          </button>
        </div>

        <div class="grid grid-cols-3 gap-3 mb-5">
          <div class="rounded-lg border border-gray-200 bg-gray-50 p-3">
            <p class="text-xs text-gray-500">Credit Limit</p>
            <p class="font-bold text-gray-900">{{ page.props.currency || "Rs." }} {{ (parseFloat(selectedCustomer.credit_limit)||0).toFixed(2) }}</p>
          </div>
          <div class="rounded-lg border border-red-200 bg-red-50 p-3">
            <p class="text-xs text-red-600">Credit Used</p>
            <p class="font-bold text-red-700">{{ page.props.currency || "Rs." }} {{ (parseFloat(selectedCustomer.credit_used)||0).toFixed(2) }}</p>
          </div>
          <div class="rounded-lg border border-green-200 bg-green-50 p-3">
            <p class="text-xs text-green-600">Available</p>
            <p class="font-bold text-green-700">{{ page.props.currency || "Rs." }} {{ (parseFloat(selectedCustomer.credit_available)||0).toFixed(2) }}</p>
          </div>
        </div>

        <h3 class="text-sm font-bold text-gray-800 mb-2">Recent Credit History</h3>
        <div class="max-h-64 overflow-y-auto border border-gray-200 rounded-lg">
          <div
            v-for="sale in (selectedCustomer.credit_history || [])"
            :key="sale.id"
            class="grid grid-cols-4 gap-2 px-3 py-2 text-xs border-b last:border-b-0"
          >
            <div>
              <p class="font-semibold text-gray-800">{{ sale.invoice_no }}</p>
              <p class="text-gray-500">{{ sale.sale_date }}</p>
            </div>
            <div class="text-right">
              <p class="text-gray-500">Amount</p>
              <p class="font-semibold">{{ (parseFloat(sale.net_amount)||0).toFixed(2) }}</p>
            </div>
            <div class="text-right">
              <p class="text-gray-500">Paid</p>
              <p class="font-semibold text-green-700">{{ (parseFloat(sale.paid_amount)||0).toFixed(2) }}</p>
            </div>
            <div class="text-right">
              <p class="text-gray-500">Due</p>
              <p class="font-bold" :class="(parseFloat(sale.balance)||0)>0 ? 'text-red-600' : 'text-green-700'">{{ (parseFloat(sale.balance)||0).toFixed(2) }}</p>
            </div>
          </div>
          <div v-if="!(selectedCustomer.credit_history || []).length" class="px-3 py-6 text-center text-sm text-gray-500">
            No sales history found
          </div>
        </div>
      </div>
    </Modal>

    <!-- Customer Create Modal -->
    <CustomerCreateModal v-model:open="showQuickAddCustomer" />
  </AppLayout>
</template>

<script setup>
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue";
import { Head, useForm, router, usePage } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
const page = usePage();
import { ref, computed, onMounted, onUnmounted, watch, nextTick } from "vue";
import { logActivity } from "@/composables/useActivityLog";
import {
  Combobox,
  ComboboxInput,
  ComboboxOptions,
  ComboboxOption,
} from "@headlessui/vue";
import Modal from "@/Components/Modal.vue";
import CustomerCreateModal from "@/Pages/Customers/Components/CustomerCreateModal.vue";

useI18n();

const props = defineProps({
  invoice_no: String,
  customers: Array,
  products: Array,
  brands: Array,
  categories: Array,
  types: Array,
  discounts: Array,
  billSetting: Object,
  quotations: Array,
  cashDrawer: Object,
  cashDrawerSummary: {
    type: Object,
    default: () => ({
      opening_balance: 0,
      cash_sales: 0,
      card_sales: 0,
      customer_credit: 0,
      sales_total: 0,
      cash_expenses: 0,
      expected_balance: 0,
      difference: null,
    }),
  },
});

// Only show active customers (status == '1' or 1)
const activeCustomers = computed(() => {
  return props.customers.filter(
    (c) => c.status === '1' || c.status === 1
  );
});

// Searchable customer dropdown
const customerSearchQuery = ref('');
const filteredCustomers = computed(() => {
  if (customerSearchQuery.value.trim() === '') {
    return activeCustomers.value;
  }
  const query = customerSearchQuery.value.toLowerCase().trim();
  return activeCustomers.value.filter((c) => c.name.toLowerCase().includes(query));
});
const getCustomerName = (customerId) => {
  if (!customerId) return '';
  return activeCustomers.value.find((c) => c.id === customerId)?.name || '';
};
const selectedCustomer = computed(() =>
  props.customers.find((customer) => customer.id === form.customer_id) || null
);

const form = useForm({
  invoice_no: props.invoice_no,
  customer_id: '', // Ensure default is empty
  customer_type: "retail", // Sale customer category remains retail or wholesale
  price_type: "retail",
  sale_date: new Date().toISOString().split("T")[0],
  items: [],
  discount: 0,
  custom_discount_type: 'fixed',
  custom_discount_value: 0,
  payment_type: 0,
  paid_amount: 0,
  payments: [], // Multiple payments
  quotation_id: null, // Track loaded quotation for status update
});

watch(() => form.customer_id, (customerId) => {
  if (customerId) {
    showCustomerCreditModal.value = true;
  } else {
    showCustomerCreditModal.value = false;
  }
});

const customDiscountType = ref('fixed');
const customDiscountValue = ref(0);

const priceType = ref("retail");
const cartRowHeight = computed(() =>
  `${Math.min(520, Math.max(260, 160 + form.items.length * 90))}px`
);

const selectedProduct = ref(null);
const selectedQuantity = ref(1);
const barcodeInput = ref("");
const barcodeField = ref(null);
const showBarcodeProductModal = ref(false);
const barcodeMatchedProducts = ref([]);
const scannedBarcode = ref("");
const barcodeSearchSource = ref("scanner");
const productSearchField = ref(null);
const cashPaymentButton = ref(null);
const paymentAmountField = ref(null);
const printReceiptButton = ref(null);
const showSuccessModal = ref(false);
const showPaymentModal = ref(false);
const showProductModal = ref(false);
const showCustomerCreditModal = ref(false);
const showQuickAddCustomer = ref(false);
const showClosingModal = ref(false);
const showHeldBillsModal = ref(false);
const paymentMethod = ref(0);
const paymentAmount = ref("");
const completedInvoice = ref("");
const completedSaleDate = ref("");
const completedCustomer = ref("");
const completedPaymentType = ref(0);
const completedPayments = ref([]);
const completedPriceType = ref("retail");
const completedItems = ref([]);
const completedTotal = ref("0.00");
const completedProductDiscount = ref("0.00");
const completedDiscount = ref("0.00");
const completedNetAmount = ref("0.00");
const completedPaid = ref("0.00");
const completedBalance = ref("0.00");

const denominations = [20, 50, 100, 500, 1000, 2000, 5000];
const emptyDenominationCounts = () =>
  Object.fromEntries(denominations.map((denomination) => [denomination, 0]));

const openingForm = useForm({
  opening_denominations: emptyDenominationCounts(),
});

const closingForm = useForm({
  closing_denominations: emptyDenominationCounts(),
});

const openingTotal = computed(() =>
  denominations.reduce(
    (total, denomination) =>
      total + denomination * Number(openingForm.opening_denominations[denomination] || 0),
    0,
  ),
);

const closingTotal = computed(() =>
  denominations.reduce(
    (total, denomination) =>
      total + denomination * Number(closingForm.closing_denominations[denomination] || 0),
    0,
  ),
);

const isCashDrawerOpen = computed(() => {
  return !!(props.cashDrawer && props.cashDrawer.status === "open");
});

const requiresOpeningBalance = computed(() => {
  return !isCashDrawerOpen.value;
});

const submitOpeningBalance = () => {
  openingForm.post(route("cash-drawer.open"), {
    preserveScroll: true,
    onSuccess: () => {
      openingForm.reset();
      router.visit(route("sales.index"));
    },
  });
};

const submitClosingBalance = () => {
  closingForm.post(route("cash-drawer.close"), {
    preserveScroll: true,
    onSuccess: () => {
      showClosingModal.value = false;
      closingForm.reset();
      router.visit(route("sales.index"));
    },
  });
};

// Quotation selector
const selectedQuotationId = ref("");

// Load quotation data into the sale form
const loadQuotationData = () => {
  if (!selectedQuotationId.value) {
    return;
  }

  const quotation = props.quotations.find((q) => q.id == selectedQuotationId.value);
  if (!quotation) {
    alert("Quotation not found");
    return;
  }

  // Confirm before loading
  if (form.items.length > 0) {
    if (!confirm("This will replace current cart items. Continue?")) {
      selectedQuotationId.value = "";
      return;
    }
  }

  // Load quotation data into form
  form.customer_id = quotation.customer_id || "";
  form.customer_type = quotation.customer_type || "retail";
  priceType.value = form.customer_type;
  form.price_type = priceType.value;
  form.discount = quotation.discount || 0;
  customDiscountType.value = 'fixed';
  customDiscountValue.value = Number(quotation.discount || 0);
  form.custom_discount_type = 'fixed';
  form.custom_discount_value = Number(quotation.discount || 0);
  form.quotation_id = quotation.id; // Store quotation ID for status update when sale completes
  form.items = quotation.items.map((item) => ({
    product_id: item.product_id,
    product_name: item.product_name,
    price: parseFloat(item.price),
    purchase_price: parseFloat(
      props.products.find((product) => product.id === item.product_id)?.purchase_price
    ) || 0,
    market_price: parseFloat(item.market_price) || 0,
    retail_price: parseFloat(item.retail_price),
    wholesale_price: parseFloat(item.wholesale_price),
    quantity: item.quantity,
     sale_unit: item.sale_unit || 'N/A',
  }));

  // Reset quotation selector
  selectedQuotationId.value = "";

  alert("Quotation data loaded! Add payment to complete the sale.");
};

// Bill settings helper
const bill = props.billSetting || {};
const billWidth = computed(() => {
  const allowed = ["58mm", "80mm", "112mm", "210mm"];
  const raw = (bill.print_size || "80mm").toString();
  return allowed.includes(raw) ? raw : "80mm";
});

// Product modal filters and pagination
const productFilters = ref({
  search: "",
  brand_id: "",
  category_id: "",
  type_id: "",
  discount_id: "",
  stock_filter: "", // '', 'low', 'out'
});

const handleCustomerCreated = (customer) => {
  // Add the new customer to the dropdown immediately
  if (customer && customer.name) {
    props.customers.push({
      id: Date.now(), // Temporary ID, will be replaced on reload
      name: customer.name,
    });
    form.customer_id = props.customers[props.customers.length - 1].id;
  }
  showQuickAddCustomer.value = false;
};
const filteredProducts = ref([]);
const currentPage = ref(1);
const itemsPerPage = ref(24);
const productQuantities = ref({});

// Infinite scroll for the always-visible product grid (embedded workspace only;
// the Advanced Filters modal keeps its existing click-based Prev/Next pagination).
const embeddedVisibleCount = ref(itemsPerPage.value);
const productGridScrollEl = ref(null);
const infiniteScrollProducts = computed(() => {
  return filteredProducts.value.slice(0, embeddedVisibleCount.value);
});

// Keyboard navigation: currently highlighted product card (Left/Right arrows, Enter to add)
const selectedProductIndex = ref(-1);
const selectedProductCardEl = ref(null);

// Keyboard navigation: category list including the "All Products" entry (Up/Down arrows)
const categoryNavList = computed(() => [{ id: '' }, ...props.categories]);
const hasMoreProducts = computed(() => {
  return embeddedVisibleCount.value < filteredProducts.value.length;
});
const onProductGridScroll = (event) => {
  const el = event.target;
  if (!hasMoreProducts.value) return;
  if (el.scrollTop + el.clientHeight >= el.scrollHeight - 150) {
    embeddedVisibleCount.value = Math.min(
      embeddedVisibleCount.value + itemsPerPage.value,
      filteredProducts.value.length
    );
  }
};
// If the first batch doesn't fill/overflow the grid area (e.g. a tall screen or
// a narrow result set), there is no scrollbar for onProductGridScroll to react to,
// so keep loading batches until it overflows or every matching product is shown.
const fillProductGridIfNeeded = async () => {
  await nextTick();
  const el = productGridScrollEl.value;
  if (!el) return;
  while (hasMoreProducts.value && el.scrollHeight <= el.clientHeight + 4) {
    embeddedVisibleCount.value = Math.min(
      embeddedVisibleCount.value + itemsPerPage.value,
      filteredProducts.value.length
    );
    await nextTick();
  }
};
watch(filteredProducts, () => {
  embeddedVisibleCount.value = itemsPerPage.value;
  selectedProductIndex.value = -1;
  fillProductGridIfNeeded();
});

watch(showSuccessModal, (visible) => {
  if (visible) {
    nextTick(() => {
      printReceiptButton.value?.focus();
    });
  }
});

// Keep the keyboard-selected product card visible when navigating with Left/Right
watch(selectedProductIndex, async () => {
  await nextTick();
  const el = Array.isArray(selectedProductCardEl.value)
    ? selectedProductCardEl.value[0]
    : selectedProductCardEl.value;
  el?.scrollIntoView?.({ block: 'nearest', inline: 'nearest' });
});

// Calculations
// Original total before product discounts
const originalTotal = computed(() => {
  return form.items.reduce((sum, item) => {
    const price =
      item.discountApplied && item.originalPrice ? item.originalPrice : item.price;
    return sum + price * item.quantity;
  }, 0);
});

const totalAmount = computed(() => {
  return form.items.reduce((sum, item) => sum + item.price * item.quantity, 0);
});

const customDiscountAmount = computed(() => {
  const value = Math.max(0, Number(customDiscountValue.value) || 0);
  if (customDiscountType.value === 'percentage') {
    return Math.min(totalAmount.value, totalAmount.value * (Math.min(value, 100) / 100));
  }
  return Math.min(totalAmount.value, value);
});

// Total product discounts applied
const totalProductDiscount = computed(() => {

  const result = form.items.reduce((sum, item, index) => {
    if (item.discountApplied && item.originalPrice) {
      const itemDiscount = (item.originalPrice - item.price) * item.quantity;
      return sum + itemDiscount;
    }

    return sum;
  }, 0);
  return result;
});

const totalProductCost = computed(() => {
  return form.items.reduce((sum, item) => {
    return sum + (parseFloat(item.purchase_price) || 0) * (parseFloat(item.quantity) || 0);
  }, 0);
});

const netAmount = computed(() => {
  return Math.round((totalAmount.value - customDiscountAmount.value + Number.EPSILON) * 100) / 100;
});

const expectedProfit = computed(() => {
  return netAmount.value - totalProductCost.value;
});

const totalPaid = computed(() => {
  const paidCents = form.payments
    .filter((payment) => Number(payment.payment_type) !== 2)
    .reduce((sum, payment) => sum + Math.round((Number(payment.amount) + Number.EPSILON) * 100), 0);
  return paidCents / 100;
});

const balance = computed(() => {
  return (Math.round(netAmount.value * 100) - Math.round(totalPaid.value * 100)) / 100;
});

const change = computed(() => {
  // Only show change if cash payment and overpaid
  const cashPaid = form.payments
    .filter((p) => p.payment_type === 0)
    .reduce((sum, p) => sum + parseFloat(p.amount), 0);
  return cashPaid > netAmount.value ? cashPaid - netAmount.value : 0;
});

// Product modal pagination computed properties
const paginatedProducts = computed(() => {
  const start = (currentPage.value - 1) * itemsPerPage.value;
  const end = start + itemsPerPage.value;
  return filteredProducts.value.slice(start, end);
});

const totalPages = computed(() => {
  return Math.ceil(filteredProducts.value.length / itemsPerPage.value);
});

const startIndex = computed(() => {
  return (currentPage.value - 1) * itemsPerPage.value;
});

const endIndex = computed(() => {
  return startIndex.value + itemsPerPage.value;
});

// Get payment type text
const getPaymentTypeText = (type) => {
  const types = {
    0: "Cash",
    1: "Card",
    2: "Credit",
  };
  return types[type] || "Cash";
};

const getCompletedPaymentAmount = (paymentType) => {
  const amountCents = completedPayments.value
    .filter((payment) => Number(payment.payment_type) === paymentType)
    .reduce((sum, payment) => sum + Math.round(Number(payment.amount) * 100), 0);
  return amountCents / 100;
};

// Get the selected product price for the cart
const getCurrentPrice = (product) => {
  const priceField = {
    purchase: "purchase_price",
    wholesale: "wholesale_price",
    retail: "retail_price",
  }[priceType.value];

  return product[priceField] ?? 0;
};

const getPriceTypeLabel = (type) => ({
  purchase: "Purchase Price",
  wholesale: "Wholesale Price",
  retail: "Retail Price",
}[type] || "Retail Price");

const selectPriceType = (type) => {
  priceType.value = type;
  form.price_type = type;
  if (type !== "purchase") {
    form.customer_type = type;
  }
  updateCartPrices();
};

// Add product by barcode
const addByBarcode = () => {
  const barcode = barcodeInput.value.trim();
  if (!barcode) return;

  barcodeInput.value = "";
  searchBarcode(barcode, "scanner");
};

const searchBarcode = (barcode, source) => {
  const matches = props.products.filter((product) => String(product.barcode || "").trim() === barcode);

  if (matches.length === 1) {
    addBarcodeProductToCart(matches[0]);
    if (source === "browse") {
      productFilters.value.search = "";
      filterProducts();
    }
    focusBarcodeSearch(source);
  } else if (matches.length > 1) {
    scannedBarcode.value = barcode;
    barcodeMatchedProducts.value = matches;
    barcodeSearchSource.value = source;
    showBarcodeProductModal.value = true;
    if (source === "browse") {
      productFilters.value.search = "";
      filterProducts();
    }
  } else if (source === "scanner") {
    alert("Product not found with barcode: " + barcode);
    focusBarcodeSearch(source);
  }
};

const addBarcodeProductToCart = (product) => {
  const existingIndex = form.items.findIndex((item) => item.product_id === product.id);
  const price = getCurrentPrice(product);

  if (existingIndex !== -1) {
    form.items[existingIndex].quantity += 1;
    return;
  }

  form.items.push({
    product_id: product.id,
    product_name: product.name,
    price: parseFloat(price),
    purchase_price: parseFloat(product.purchase_price) || 0,
    market_price: parseFloat(product.market_price) || 0,
    quantity: 1,
    sale_unit: product.salesUnit ? product.salesUnit.name : "Not found",
    discount: product.discount
      ? {
          name: product.discount.name,
          value: product.discount.value,
          type: product.discount.type,
        }
      : null,
    discountType: product.discount && Number(product.discount.type) === 0 ? "percentage" : "fixed",
    discountValue: Number(product.discount?.value) || 0,
    discountApplied: false,
  });
};

const selectBarcodeProduct = (product) => {
  addBarcodeProductToCart(product);
  closeBarcodeProductModal();
};

const closeBarcodeProductModal = () => {
  showBarcodeProductModal.value = false;
  barcodeMatchedProducts.value = [];
  scannedBarcode.value = "";
  focusBarcodeSearch(barcodeSearchSource.value);
  barcodeSearchSource.value = "scanner";
};

const focusBarcodeSearch = (source) => {
  if (source === "browse") {
    productSearchField.value?.focus();
  } else {
    barcodeField.value?.focus();
  }
};

// Add product to cart
const addToCart = (product) => {
  // Check if product is already in cart
  const existingIndex = form.items.findIndex((item) => item.product_id === product.id);

  if (existingIndex !== -1) {
    // Product already in cart - increase its quantity
    form.items[existingIndex].quantity += productQuantities.value[product.id] || 1;
  } else {
    // Product not in cart - add it
    const price = getCurrentPrice(product);

    form.items.push({
      product_id: product.id,
      product_name: product.name,
      price: parseFloat(price),
      purchase_price: parseFloat(product.purchase_price) || 0,
      market_price: parseFloat(product.market_price) || 0,
      quantity: productQuantities.value[product.id] || 1,
      sale_unit: product.salesUnit ? product.salesUnit.name : 'Not found',
      discount: product.discount
        ? {
            name: product.discount.name,
            value: product.discount.value,
            type: product.discount.type,
          }
        : null,
      discountType: product.discount && Number(product.discount.type) === 0 ? "percentage" : "fixed",
      discountValue: Number(product.discount?.value) || 0,
      discountApplied: false,
    });

    // Reset quantity input after adding
    productQuantities.value[product.id] = 1;
  }
};

const applyDiscount = (index) => {
  const item = form.items[index];

  if (item.discountApplied) return;

  item.price = item.price - 20; // Rs.100 → Rs.80
  item.discountApplied = true;
};



// Remove item from cart
const removeItem = (index) => {
  form.items.splice(index, 1);
  barcodeField.value?.focus();
};

// Apply discount to cart item
const getItemDiscountLabel = (item) => {
  const value = Number(item.discountValue) || 0;
  return item.discountType === "percentage"
    ? `Discount (${value}%)`
    : `Discount (LKR ${value.toFixed(2)} each)`;
};

const getItemDiscountAmount = (item, basePrice) => {
  const value = Math.max(0, Number(item.discountValue) || 0);
  return item.discountType === "percentage"
    ? basePrice * (Math.min(value, 100) / 100)
    : Math.min(basePrice, value);
};

const setItemDiscountType = (index, type) => {
  const item = form.items[index];
  item.discountType = type;
  if (item.discountApplied) {
    item.discountValue = Math.max(
      0,
      Number(item.discountValue) || 0
    );
    item.discountValue = type === "percentage"
      ? Math.min(item.discountValue, 100)
      : Math.min(item.discountValue, Number(item.originalPrice) || 0);
    item.price = Math.max(
      0,
      Number(item.originalPrice) - getItemDiscountAmount(item, Number(item.originalPrice))
    );
  }
};

const updateItemDiscount = (index) => {
  const item = form.items[index];
  if (!item.discountApplied) return;

  if (item.discountValue === "" || item.discountValue == null) {
    item.price = Number(item.originalPrice) || 0;
    return;
  }

  const originalPrice = Number(item.originalPrice) || 0;
  item.discountValue = item.discountType === "percentage"
    ? Math.min(Math.max(0, Number(item.discountValue) || 0), 100)
    : Math.min(Math.max(0, Number(item.discountValue) || 0), originalPrice);
  item.price = Math.max(0, originalPrice - getItemDiscountAmount(item, originalPrice));
};

const applyItemDiscount = (index) => {
  const item = form.items[index];
  if (item.discountApplied) return;

  item.originalPrice = Number(item.price) || 0;
  item.discountValue = item.discountType === "percentage"
    ? Math.min(Math.max(0, Number(item.discountValue) || 0), 100)
    : Math.min(Math.max(0, Number(item.discountValue) || 0), item.originalPrice);
  item.price = Math.max(
    0,
    item.originalPrice - getItemDiscountAmount(item, item.originalPrice)
  );
  item.discountApplied = true;
};

const removeItemDiscount = (index) => {
  const item = form.items[index];
  if (!item.discountApplied) return;

  item.price = item.originalPrice;
  item.discountApplied = false;
};


// Update quantity in cart
const updateQuantity = (index, newQty) => {
  const quantity = Math.round((parseFloat(newQty) || 0) * 100) / 100;
  if (quantity > 0) {
    form.items[index].quantity = quantity;
  }
};

// Allow the input to be temporarily empty while typing; do not remove the cart row.
const updateQuantityInput = (index, value) => {
  if (String(value).trim() === "") return;

  const quantity = parseFloat(value);
  if (Number.isFinite(quantity) && quantity > 0) {
    updateQuantity(index, quantity);
  }
};

// Update price in cart (manual override)
const updatePrice = (index, newPrice) => {
  const price = Math.max(0, parseFloat(newPrice) || 0);
  form.items[index].price = price;
  form.items[index].discountApplied = false;
  form.items[index].originalPrice = null;
};

// Clear cart
const clearCart = () => {
  if (confirm("Are you sure you want to clear the cart?")) {
    form.items = [];
    form.discount = 0;
    form.custom_discount_type = 'fixed';
    form.custom_discount_value = 0;
    customDiscountType.value = 'fixed';
    customDiscountValue.value = 0;
    form.payments = [];
    completedPayments.value = [];
    form.quotation_id = null; // Reset quotation reference
    barcodeField.value?.focus();
  }
};

// Held bills: park the current cart so a new bill can be started, and
// resume/discard parked bills later. Persisted to localStorage so they
// survive a page refresh.
const HELD_BILLS_STORAGE_KEY = "pos_held_bills";
const heldBills = ref([]);

const saveHeldBillsToStorage = () => {
  localStorage.setItem(HELD_BILLS_STORAGE_KEY, JSON.stringify(heldBills.value));
};

const loadHeldBillsFromStorage = () => {
  try {
    const stored = localStorage.getItem(HELD_BILLS_STORAGE_KEY);
    heldBills.value = stored ? JSON.parse(stored) : [];
  } catch (e) {
    heldBills.value = [];
  }
};

const formatHeldTime = (isoString) => {
  const date = new Date(isoString);
  return date.toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" });
};

const holdBill = () => {
  if (form.items.length === 0) return;

  heldBills.value.push({
    id: Date.now(),
    held_at: new Date().toISOString(),
    customer_id: form.customer_id,
    customer_name: getCustomerName(form.customer_id) || "Walk-in",
    customer_type: form.customer_type,
    price_type: priceType.value,
    discount: customDiscountAmount.value,
    custom_discount_type: customDiscountType.value,
    custom_discount_value: customDiscountValue.value,
    items: JSON.parse(JSON.stringify(form.items)),
    total: form.items.reduce((sum, item) => sum + item.price * item.quantity, 0),
  });
  saveHeldBillsToStorage();

  // Reset the workspace so a new bill can be started
  form.items = [];
  form.customer_id = "";
  form.customer_type = "retail";
  priceType.value = "retail";
  form.price_type = "retail";
  form.discount = 0;
  form.custom_discount_type = 'fixed';
  form.custom_discount_value = 0;
  customDiscountType.value = 'fixed';
  customDiscountValue.value = 0;
  form.payments = [];
  completedPayments.value = [];
  form.paid_amount = 0;
  form.quotation_id = null;

  barcodeField.value?.focus();
};

const resumeHeldBill = (bill) => {
  if (
    form.items.length > 0 &&
    !confirm("The current cart has items. Resuming this held bill will replace them. Continue?")
  ) {
    return;
  }

  form.items = JSON.parse(JSON.stringify(bill.items));
  form.customer_id = bill.customer_id;
  form.customer_type = bill.customer_type;
  priceType.value = bill.price_type || bill.customer_type || "retail";
  form.price_type = priceType.value;
  customDiscountType.value = bill.custom_discount_type || 'fixed';
  customDiscountValue.value = Number(bill.custom_discount_value ?? bill.discount ?? 0);
  form.discount = customDiscountAmount.value;
  form.custom_discount_type = customDiscountType.value;
  form.custom_discount_value = customDiscountValue.value;

  heldBills.value = heldBills.value.filter((b) => b.id !== bill.id);
  saveHeldBillsToStorage();

  showHeldBillsModal.value = false;
};

const deleteHeldBill = (bill) => {
  if (!confirm("Discard this held bill? This cannot be undone.")) return;
  heldBills.value = heldBills.value.filter((b) => b.id !== bill.id);
  saveHeldBillsToStorage();
};

// Add payment
const addPayment = async () => {
  const parsedAmount = parseFloat(paymentAmount.value);
  const selectedPaymentMethod = paymentMethod.value;

  if (!Number.isFinite(parsedAmount) || parsedAmount <= 0) {
    alert("Please enter a valid amount");
    return;
  }

  const amountCents = Math.round((parsedAmount + Number.EPSILON) * 100);
  const remainingCents = Math.round(netAmount.value * 100) - Math.round(totalPaid.value * 100);
  const remaining = remainingCents / 100;
  if (selectedPaymentMethod === 2) {
    if (!form.customer_id) {
      alert("Please select a customer before using Credit.");
      return;
    }
    if (amountCents > remainingCents) {
      alert(`Credit amount cannot exceed remaining balance: Rs. ${(remaining||0).toFixed(2)}`);
      return;
    }
  }
  // Allow overpayment only for cash
  if (paymentMethod.value !== 0 && amountCents > remainingCents) {
    alert(`Amount cannot exceed remaining balance: Rs. ${(remaining||0).toFixed(2)}`);
    return;
  }

  form.payments.push({
    payment_type: selectedPaymentMethod,
    amount: amountCents / 100,
  });

  await logActivity("create", "sales", {
    action: "add_payment",
    payment_type: getPaymentTypeText(selectedPaymentMethod),
    amount: parsedAmount,
  });

  paymentAmount.value = "";
  paymentMethod.value = 0;

  // Auto-close modal if fully paid or overpaid (for cash)
  if (selectedPaymentMethod === 2 || balance.value <= 0) {
    showPaymentModal.value = false;
  }
};

// Remove payment
const removePayment = (index) => {
  form.payments.splice(index, 1);
};

// Open payment modal
const openPaymentModal = () => {
  if (requiresOpeningBalance.value) {
    alert("Please enter opening balance before adding payment.");
    return;
  }

  if (form.items.length === 0) {
    alert("Please add items to cart");
    return;
  }
  showPaymentModal.value = true;
  paymentMethod.value = 0;
  paymentAmount.value = balance.value > 0 ? balance.value.toFixed(2) : "";
  nextTick(() => {
    cashPaymentButton.value?.focus();
  });
};

const selectPaymentMethod = (method) => {
  paymentMethod.value = method;
};

const normalizeAmountInput = (value) => {
  let sanitized = String(value ?? "").replace(/[^\d.]/g, "");
  const firstDot = sanitized.indexOf(".");
  if (firstDot !== -1) {
    sanitized =
      sanitized.slice(0, firstDot + 1) + sanitized.slice(firstDot + 1).replace(/\./g, "");
  }
  return sanitized;
};

const onPaymentAmountInput = (event) => {
  paymentAmount.value = normalizeAmountInput(event.target.value);
};

const finalizePaymentAmount = () => {
  const numericValue = parseFloat(paymentAmount.value);

  if (!Number.isFinite(numericValue)) {
    paymentAmount.value = "";
    return;
  }

  paymentAmount.value = numericValue.toFixed(2);
};

const addQuickAmount = (value) => {
  paymentAmount.value = String(value);
};

const handleKeypadPress = (key) => {
  if (key === "C") {
    paymentAmount.value = "";
    return;
  }

  if (key === "←") {
    paymentAmount.value = paymentAmount.value.slice(0, -1);
    return;
  }

  paymentAmount.value = `${paymentAmount.value}${key}`;
};

// Product modal methods
const openProductModal = () => {
  showProductModal.value = true;
  filterProducts();
  // Initialize all product quantities to 1
  props.products.forEach((product) => {
    if (!productQuantities.value[product.id]) {
      productQuantities.value[product.id] = 1;
    }
  });
};

const closeProductModal = () => {
  showProductModal.value = false;
  barcodeField.value?.focus();
};

const filterProducts = () => {
  let filtered = [...props.products];

  // Search filter
  if (productFilters.value.search.trim()) {
    const searchTerm = productFilters.value.search.toLowerCase().trim();
    filtered = filtered.filter((p) =>
      p.name.toLowerCase().includes(searchTerm) ||
      (p.product_search_code && p.product_search_code.toLowerCase().includes(searchTerm)) ||
      String(p.barcode || "").toLowerCase().includes(searchTerm)
    );
  }

  if (productFilters.value.brand_id) {
    filtered = filtered.filter((p) => p.brand_id == productFilters.value.brand_id);
  }
  if (productFilters.value.category_id) {
    filtered = filtered.filter((p) => p.category_id == productFilters.value.category_id);
  }
  if (productFilters.value.type_id) {
    filtered = filtered.filter((p) => p.type_id == productFilters.value.type_id);
  }
  if (productFilters.value.discount_id) {
    filtered = filtered.filter((p) => p.discount_id == productFilters.value.discount_id);
  }

  // Stock filter: 'low' => low stock (but not out), 'out' => out of stock
  if (productFilters.value.stock_filter === "low") {
    filtered = filtered.filter((p) => isLowStock(p));
  }

  if (productFilters.value.stock_filter === "out") {
    filtered = filtered.filter((p) => isOutOfStock(p));
  }

  filteredProducts.value = filtered;
  currentPage.value = 1;
};

const clearFilters = () => {
  productFilters.value = {
    search: "",
    brand_id: "",
    category_id: "",
    type_id: "",
    discount_id: "",
    stock_filter: "",
  };
  filterProducts();
};

const openCustomerModal = () => {
  showQuickAddCustomer.value = true;
};

const selectProductFromModal = async (product) => {
  // Get quantity from input or default to 1
  const quantity = productQuantities.value[product.id] || 1;

  if (quantity <= 0 || quantity > product.shop_quantity_in_sales_unit) {
    alert(`Please enter a valid quantity (0.01-${product.shop_quantity_in_sales_unit})`);
    return;
  }

  // Add product directly to cart
  const existingIndex = form.items.findIndex((item) => item.product_id === product.id);
  const price = getCurrentPrice(product);

  if (existingIndex !== -1) {
    form.items[existingIndex].quantity += quantity;
  } else {
    form.items.push({
      product_id: product.id,
      product_name: product.name,
      price: parseFloat(price),
      purchase_price: parseFloat(product.purchase_price) || 0,
      quantity: quantity,
      discount: product.discount
        ? {
            name: product.discount.name,
            value: product.discount.value,
            type: product.discount.type,
          }
        : null,
    });
  }

  await logActivity("create", "sales", {
    action: "add_to_cart_from_modal",
    product_id: product.id,
    product_name: product.name,
    quantity: quantity,
  });

  // Reset quantity input
  productQuantities.value[product.id] = 1;
};

// Check if product is in cart
const isProductInCart = (productId) => {
  return form.items.some((item) => item.product_id === productId);
};

// Get product quantity in cart
const getProductCartQuantity = (productId) => {
  const item = form.items.find((item) => item.product_id === productId);
  return item ? item.quantity : 0;
};

// Check if product has low stock
const isLowStock = (product) => {
  const margin = product.shop_low_stock_margin || 0;
  return product.shop_quantity_in_sales_unit > 0 && product.shop_quantity_in_sales_unit <= margin;
};

const isOutOfStock = (product) => {
  return product.shop_quantity_in_sales_unit <= 0;
};

const nextPage = () => {
  if (currentPage.value < totalPages.value) {
    currentPage.value++;
  }
};

const prevPage = () => {
  if (currentPage.value > 1) {
    currentPage.value--;
  }
};

const updateCartPrices = () => {
  form.items.forEach((item) => {
    const product = props.products.find((p) => p.id === item.product_id);
    if (product) {
      const selectedPrice = parseFloat(getCurrentPrice(product)) || 0;
      item.purchase_price = parseFloat(product.purchase_price) || 0;

      if (item.discountApplied) {
        item.originalPrice = selectedPrice;
        item.price = Math.max(
          0,
          selectedPrice - getItemDiscountAmount(item, selectedPrice)
        );
      } else {
        item.price = selectedPrice;
      }
    }
  });
};

// Submit sale with multiple payments
const submitSale = () => {
  if (requiresOpeningBalance.value) {
    alert("Please enter opening balance before creating invoices.");
    return;
  }

  if (form.items.length === 0) {
    alert("Please add items to cart");
    return;
  }

  if (form.payments.length === 0) {
    alert("Please click the Payment button to proceed.");
    return;
  }

  if (balance.value > 0) {
    if (!confirm(`Unpaid balance: Rs. ${(balance.value||0).toFixed(2)}. Continue?`)) {
      return;
    }
  }

  // Store sale data before submitting
  completedInvoice.value = form.invoice_no;
  completedSaleDate.value = form.sale_date;
  completedCustomer.value =
    props.customers.find((c) => c.id === form.customer_id)?.name || "";
  completedPaymentType.value =
    form.payments.length > 0 ? form.payments[0].payment_type : 0;
  completedPayments.value = form.payments.map((payment) => ({
    payment_type: payment.payment_type,
    amount: (Math.round(Number(payment.amount) * 100) / 100).toFixed(2),
  }));
  completedPriceType.value = priceType.value;
  form.price_type = priceType.value;
  form.discount = customDiscountAmount.value;
  form.custom_discount_type = customDiscountType.value;
  form.custom_discount_value = customDiscountValue.value;
  form.items = form.items.map((item) => ({
    ...item,
    original_price:
      item.discountApplied && item.originalPrice != null
        ? item.originalPrice
        : item.price,
  }));
  completedItems.value = form.items.map((item) => ({
    ...item,
    product_discount_amount: item.discountApplied
      ? Math.max(0, (Number(item.original_price) - Number(item.price)) * Number(item.quantity))
      : 0,
  }));
  completedTotal.value = (originalTotal.value||0).toFixed(2);
  completedProductDiscount.value = (totalProductDiscount.value||0).toFixed(2);
  completedDiscount.value = (customDiscountAmount.value || 0).toFixed(2);
  completedNetAmount.value = (netAmount.value||0).toFixed(2);
  completedPaid.value = (totalPaid.value||0).toFixed(2);
  completedBalance.value = (balance.value||0).toFixed(2);

  form.post(route("sales.store"), {
    preserveScroll: true,
    onSuccess: async () => {
      await logActivity("create", "sales", {
        action: "complete_sale",
        invoice_no: form.invoice_no,
        customer_id: form.customer_id,
        items_count: form.items.length,
        total_amount: totalAmount.value,
        payments_count: form.payments.length,
        net_amount: netAmount.value,
      });

      // Auto-print only when bill setting enables it
      const shouldAutoPrint = !!(
        bill &&
        (bill.auto_print === 1 || bill.auto_print === "1" || bill.auto_print === true)
      );

      if (shouldAutoPrint) {
        let receiptOpened = false;
        try {
          receiptOpened = printReceipt();
        } catch (e) {
          console.error("Auto print failed:", e);
        }

        if (receiptOpened) {
          setTimeout(() => {
            router.visit(route("sales.index"));
          }, 800);
        } else {
          showSuccessModal.value = true;
        }
      } else {
        // Show confirmation modal when auto-print is disabled
        showSuccessModal.value = true;
      }

      showPaymentModal.value = false;
    },
    onError: (errors) => {
      console.error("Sale error:", errors);
      const firstError = Object.values(errors).flat().find(Boolean);
      let errorMsg = firstError
        ? String(firstError)
        : "Sale failed. Please try again.";
      if (errors.cash_drawer) errorMsg = String(errors.cash_drawer);
      else if (errors.invoice_no) errorMsg = String(errors.invoice_no);
      else if (errors.items) errorMsg = String(errors.items);
      else if (errors.payments) errorMsg = String(errors.payments);
      else if (errors.error) errorMsg = String(errors.error);
      alert(errorMsg);
    },
  });
};

// Print receipt
const printReceipt = () => {
  const bill = props.billSetting || {};
  const rawSize = (bill.print_size || "80mm").toString();
  const allowedSizes = ["58mm", "80mm", "112mm", "210mm"];
  const width = allowedSizes.includes(rawSize) ? rawSize : "80mm";
  const popupWidth = Math.max((window.screen?.availWidth || window.innerWidth || 1200) - 40, 900);
  const popupHeight = Math.max((window.screen?.availHeight || window.innerHeight || 900) - 40, 700);
  const popupLeft = Math.max(Math.floor(((window.screen?.availWidth || popupWidth) - popupWidth) / 2), 0);
  const popupTop = Math.max(Math.floor(((window.screen?.availHeight || popupHeight) - popupHeight) / 2), 0);

  const printWindow = window.open(
    "",
    "_blank",
    `width=${popupWidth},height=${popupHeight},left=${popupLeft},top=${popupTop},resizable=yes,scrollbars=yes`
  );

  if (!printWindow) {
    alert("Please allow pop-ups to print receipt");
    return false;
  }

  const receiptContent = `
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Receipt - ${completedInvoice.value}</title>
            <style>
                @page {
                    size: ${width} auto;
                    margin: 0;
                }
                @media print {
                    body {
                        margin: 0;
                        padding: 0;
                    }
                }
                * {
                    margin: 0;
                    padding: 0;
                    box-sizing: border-box;
                }
                body {
                    font-family: 'Poppins', Poppins, monospace;
                  font-size: 12px;
                    width: ${width};
                    margin: 0;
                    padding: 1mm 1mm;
                    background: white;
                    color: #000;
                    line-height: 1.4;
                    font-weight: 700;
                    -webkit-print-color-adjust: exact;
                    print-color-adjust: exact;
                }
                .receipt-container {
                  width: 100%;
                  max-width: ${width};
                }
                .header {
                    text-align: center;
                    margin-bottom: 8px;
                    padding-bottom: 8px;
                    border-bottom: 2px dashed #000;
                }
                .header h1 {
                  font-size: 16px;
                    font-weight: 900;
                    margin-bottom: 4px;
                    text-transform: uppercase;
                    color: #000;
                }
                .header p {
                  font-size: 11px;
                    margin: 1px 0;
                    line-height: 1.3;
                    font-weight: 600;
                    color: #000;
                }
                .info {
                    margin: 8px 0;
                  font-size: 11px;
                    font-weight: 600;
                    color: #000;
                }
                .info-row {
                    display: flex;
                    justify-content: space-between;
                    margin: 2px 0;
                    line-height: 1.3;
                    color: #000;
                }

                .items-table {
                    width: 100%;
                    margin: 8px 0;
                    font-size: 13px;
                    border-collapse: collapse;
                    font-weight: 600;
                    color: #000;
                }
                .items-table th {
                    text-align: left;
                    border-bottom: 2px solid #000;
                    padding: 3px 2px;
                    font-weight: 800;
                    font-size: 11px;
                    color: #000;
                }
                .items-table th.item-price {
                  text-align: center;
                }
                .items-table th.item-total {
                  text-align: right;
                }
                .items-table td {
                    padding: 2px 2px;
                    vertical-align: top;
                    font-weight: 600;
                    color: #000;
                }
                .item-name-row {
                    page-break-inside: avoid;
                    break-inside: avoid;
                }
                .item-name-row td {
                    border-bottom: none;
                    padding-bottom: 0;
                    font-weight: 800;
                    font-size: 13px;
                }
                .item-data-row {
                    page-break-inside: avoid;
                    break-inside: avoid;
                }
                .item-data-row td {
                    border-bottom: 1px dotted #000;
                    padding-top: 0;
                    font-size: 14px;
                }
                .item-name {
                    width: 22%;
                    word-wrap: break-word;
                }
                .item-qty {
                    width: 10%;
                    text-align: center;
                }
                .item-price {
                    width: 30%;
                    text-align: center;
                }
                .item-total {
                    width: 21%;
                    text-align: right;
                }
                .totals {
                    margin-top: 8px;
                  font-size: 11px;
                    font-weight: 600;
                    color: #000;
                    page-break-inside: avoid;
                    break-inside: avoid;
                }
                .total-row {
                    display: flex;
                    justify-content: space-between;
                    margin: 3px 0;
                    line-height: 1.4;
                    font-weight: 700;
                    color: #000;
                }
                .total-row.grand {
                  font-size: 14px;
                    font-weight: 900;
                    border-top: 2px solid #000;
                    border-bottom: 2px solid #000;
                    padding: 6px 0;
                    margin: 8px 0;
                    color: #000;
                }
                .footer {
                    text-align: center;
                    margin-top: 12px;
                    padding-top: 8px;
                    border-top: 2px dashed #000;
                  font-size: 11px;
                    font-weight: 600;
                    color: #000;
                }
                .footer p {
                    margin: 2px 0;
                    line-height: 1.3;
                    color: #000;
                }
            </style>
        </head>
        <body>
            <div class="receipt-container">
                <div class="header">
                    <div style="margin-bottom:6px;"><img src="/images/logo.png" alt="logo" style="max-height:80px; max-width:100%; object-fit:contain;"/></div>
                    <h1>${bill.company_name || "SALES RECEIPT"}</h1>
                    ${bill.address ? `<p>${bill.address}</p>` : ""}
                    ${
                      bill.mobile_1 || bill.mobile_2
                        ? `<p>Tel: ${[bill.mobile_1, bill.mobile_2]
                            .filter(Boolean)
                            .join(" / ")}</p>`
                        : ""
                    }
                    ${bill.email ? `<p>${bill.email}</p>` : ""}
                    ${bill.website_url ? `<p>${bill.website_url}</p>` : ""}
                </div>

                <div class="info">
                    <div class="info-row">
                        <span><strong>Invoice:</strong></span>
                        <span>${completedInvoice.value}</span>
                    </div>
                    <div class="info-row">
                        <span><strong>Date:</strong></span>
                        <span>${completedSaleDate.value}</span>
                    </div>
                    <div class="info-row">
                        <span><strong>Customer:</strong></span>
                        <span>${completedCustomer.value}</span>
                    </div>
                    <div class="info-row">
                        <span><strong>Price Type:</strong></span>
                        <span>${getPriceTypeLabel(completedPriceType.value)}</span>
                    </div>
                    <div class="info-row">
                        <span><strong>Payments:</strong></span>
                        <span>${completedPayments.value.map((payment) =>
                            `${getPaymentTypeText(payment.payment_type)}: ${page.props.currency || "Rs."}${payment.amount}`
                        ).join("<br>")}</span>
                    </div>
                </div>


                <table class="items-table">
                    <thead>
                        <tr>
                            <th class="item-name">Item</th>
                            <th class="item-price">Price</th>
                             
                            <th class="item-price">Qty</th>
                            <th class="item-total">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${completedItems.value
                          .map((item) => {
                            const quantity = Number(item.quantity) || 0;
                            const unitPrice = Number(item.original_price ?? item.price) || 0;
                            const productDiscount = Number(item.product_discount_amount) || 0;
                            const lineTotal = (Number(item.price) || 0) * quantity;
                            return `
                            <tr class="item-name-row">
                                <td colspan="4">${item.product_name}</td>
                            </tr>
                            <tr class="item-data-row">
                                <td></td>
                                <td class="item-price">${unitPrice.toFixed(2)}</td>
                               
                                <td class="item-price">${quantity}</td>
                                <td class="item-total">${lineTotal.toFixed(2)}</td>
                            </tr>
                            ${
                              productDiscount > 0
                                ? `<tr class="item-data-row"><td colspan="4" style="text-align:right;">${getItemDiscountLabel(item)} off: - ${page.props.currency || "Rs."} ${productDiscount.toFixed(2)}</td></tr>`
                                : ""
                            }
                        `;
                          })
                          .join("")}
                    </tbody>
                </table>


               <div class="totals">
    <div class="total-row">
        <span>Sub Total:</span>
        <span>${page.props.currency || "Rs."} ${completedTotal.value}</span>
    </div>

    ${
      parseFloat(completedProductDiscount.value) > 0
        ? `
    <div class="total-row" style="color: green;">
        <span>Product Discount:</span>
        <span>- ${page.props.currency || "Rs."} ${completedProductDiscount.value}</span>
    </div>
    `
        : ""
    }

    ${
      parseFloat(completedDiscount.value) > 0
        ? `
    <div class="total-row">
        <span>Additional Discount:</span>
        <span>- ${page.props.currency || "Rs."} ${completedDiscount.value}</span>
    </div>
    `
        : ""
    }

    <div class="total-row grand">
        <span>Total:</span>
        <span>${page.props.currency || "Rs."} ${completedNetAmount.value}</span>
    </div>

    <div class="total-row">
        <span>Paid:</span>
        <span>${page.props.currency || "Rs."} ${completedPaid.value}</span>
    </div>

    ${[0, 1]
      .filter((paymentType) => getCompletedPaymentAmount(paymentType) > 0)
      .map((paymentType) => `
    <div class="total-row">
        <span>${getPaymentTypeText(paymentType)} Paid:</span>
        <span>${page.props.currency || "Rs."} ${getCompletedPaymentAmount(paymentType).toFixed(2)}</span>
    </div>
    `)
      .join("")}

    <div class="total-row" style="font-weight: bold;">
        <span>
            ${
              parseFloat(completedBalance.value) > 0
                ? "Balance Due:"
                : "Change:"
            }
        </span>

        <span>${page.props.currency || "Rs."} ${Math.abs(
          parseFloat(completedBalance.value)
        ).toFixed(2)}</span>
    </div>


    <div class="total-row">
        <span>Items:</span>
        <span>${completedItems.value.reduce((sum, item) => sum + item.quantity, 0)}</span>
    </div>
</div>

                <div class="footer">

                    <p>
                        ${bill.footer_description || "Thank you for your business - POS System"}
                        </p>

                </div>
            </div>

            <script type="text/javascript">
                let printExecuted = false;

                function fitPageToContent() {
                    var heightPx = Math.max(
                        document.body.scrollHeight,
                        document.body.offsetHeight,
                        document.documentElement.scrollHeight,
                        document.documentElement.offsetHeight
                    );
                    var heightMm = Math.ceil((heightPx / 96 * 25.4) * 1.08) + 20;
                    var styleEl = document.createElement('style');
                    styleEl.innerHTML = '@page { size: ${width} ' + heightMm + 'mm; margin: 0; }';
                    document.head.appendChild(styleEl);
                }

                function doPrint() {
                    if (printExecuted) return;
                    printExecuted = true;
                    fitPageToContent();
                    setTimeout(function() {
                        window.print();
                    }, 50);
                }

                window.onload = function() {
                    setTimeout(function() {
                        if (document.fonts && document.fonts.ready) {
                            document.fonts.ready.then(doPrint).catch(doPrint);
                        } else {
                            doPrint();
                        }
                    }, 300);
                }

                window.onafterprint = function() {
                    setTimeout(function() {
                        window.close();
                    }, 200);
                }

            <\/script>
        </body>
        </html>
    `;

  printWindow.document.write(receiptContent);
  printWindow.document.close();
  return true;
};

// Close modal and reload
const closeModal = () => {
  showSuccessModal.value = false;
  router.visit(route("sales.index"));
};

// Print from success modal then close and redirect
const printAndClose = () => {
  try {
    if (!printReceipt()) return;
  } catch (e) {
    console.error("Print failed:", e);
  }

  // Close modal and redirect after a short delay to allow print dialog
  showSuccessModal.value = false;
  setTimeout(() => {
    router.visit(route("sales.index"));
  }, 800);
};

// Keyboard shortcuts
const handleKeyDown = (event) => {
  // Check if F8 is pressed using multiple methods
  const isF8 = event.key === 'F8' ||
               event.keyCode === 119 ||
               event.code === 'F8';

  // Check if F9 is pressed using multiple methods
  const isF9 = event.key === 'F9' ||
               event.keyCode === 120 ||
               event.code === 'F9';

  // Check if F10 is pressed using multiple methods
  const isF10 = event.key === 'F10' ||
                event.keyCode === 121 ||
                event.code === 'F10';

  // Check if ESC is pressed
  const isESC = event.key === 'Escape' ||
                event.keyCode === 27 ||
                event.code === 'Escape';

  // Check if Delete is pressed
  const isDelete = event.key === 'Delete' ||
                   event.keyCode === 46 ||
                   event.code === 'Delete';

  // Check if F1 is pressed
  const isF1 = event.key === 'F1' ||
               event.keyCode === 112 ||
               event.code === 'F1';

  // Check arrow keys: Up/Down navigate categories, Left/Right navigate products
  const isArrowUp = event.key === 'ArrowUp' || event.keyCode === 38;
  const isArrowDown = event.key === 'ArrowDown' || event.keyCode === 40;
  const isArrowLeft = event.key === 'ArrowLeft' || event.keyCode === 37;
  const isArrowRight = event.key === 'ArrowRight' || event.keyCode === 39;

  // Check if Enter is pressed (used to add the keyboard-selected product to the cart)
  const isEnter = event.key === 'Enter' || event.keyCode === 13;

  if (isF1) {
    // Prevent the browser's default F1 (help) behavior
    event.preventDefault();
    event.stopPropagation();
    event.stopImmediatePropagation();

    if (productSearchField.value) {
      productSearchField.value.focus();
      productSearchField.value.select();
    }

    return;
  }

  if (isF8) {
    // Completely prevent default and stop propagation
    event.preventDefault();
    event.stopPropagation();
    event.stopImmediatePropagation();

    // Don't trigger if user is actively typing in form fields (except barcode field)
    const activeElement = document.activeElement;
    const isInputField = ['INPUT', 'TEXTAREA', 'SELECT'].includes(activeElement?.tagName);
    const isBarcodeField = activeElement === barcodeField.value;

    if ((!isInputField || isBarcodeField) && form.items.length > 0) {
      clearCart();
    }

    return false;
  }

  if (isF9) {
    // Completely prevent default and stop propagation
    event.preventDefault();
    event.stopPropagation();
    event.stopImmediatePropagation();

    // Don't trigger if user is actively typing in form fields (except barcode field)
    const activeElement = document.activeElement;
    const isInputField = ['INPUT', 'TEXTAREA', 'SELECT'].includes(activeElement?.tagName);
    const isBarcodeField = activeElement === barcodeField.value;

    // Check if sale can be completed (has items and payments, not already processing)
    if ((!isInputField || isBarcodeField) && form.items.length > 0 && form.payments.length > 0 && !form.processing) {
      submitSale();
    }

    return false;
  }

  if (isF10) {
    // Completely prevent default and stop propagation
    event.preventDefault();
    event.stopPropagation();
    event.stopImmediatePropagation();

    // Don't trigger if user is actively typing in form fields (except barcode field)
    const activeElement = document.activeElement;
    const isInputField = ['INPUT', 'TEXTAREA', 'SELECT'].includes(activeElement?.tagName);
    const isBarcodeField = activeElement === barcodeField.value;

    if (!isInputField || isBarcodeField) {
      openPaymentModal();
    }

    return false;
  }

  if (isESC) {
    // Prevent default ESC behavior
    event.preventDefault();
    event.stopPropagation();

    // Focus the barcode field
    if (barcodeField.value) {
      barcodeField.value.focus();
      barcodeField.value.select();
    }
    return false;
  }

  if (isDelete) {
    // Don't trigger if user is actively typing in form fields (except barcode field)
    const activeElement = document.activeElement;
    const isInputField = ['INPUT', 'TEXTAREA', 'SELECT'].includes(activeElement?.tagName);
    const isBarcodeField = activeElement === barcodeField.value;

    if ((!isInputField || isBarcodeField) && form.items.length > 0) {
      event.preventDefault();
      event.stopPropagation();
      event.stopImmediatePropagation();

      // Remove the last item in the cart, one press at a time
      removeItem(form.items.length - 1);
    }

    return false;
  }

  if (isArrowUp || isArrowDown) {
    // Don't trigger if user is actively typing in form fields (except barcode field)
    const activeElement = document.activeElement;
    const isInputField = ['INPUT', 'TEXTAREA', 'SELECT'].includes(activeElement?.tagName);
    const isBarcodeField = activeElement === barcodeField.value;

    if (!isInputField || isBarcodeField) {
      event.preventDefault();

      // Select the previous (Up) or next (Down) category, including "All Products"
      const navList = categoryNavList.value;
      const currentIndex = navList.findIndex(
        (c) => String(c.id) === String(productFilters.value.category_id)
      );
      const startIndex = currentIndex === -1 ? 0 : currentIndex;
      const newIndex = isArrowUp
        ? Math.max(0, startIndex - 1)
        : Math.min(navList.length - 1, startIndex + 1);

      productFilters.value.category_id = navList[newIndex].id;
      filterProducts();
    }

    return false;
  }

  if (isArrowLeft || isArrowRight) {
    // Don't trigger if user is actively typing in form fields (except barcode field)
    const activeElement = document.activeElement;
    const isInputField = ['INPUT', 'TEXTAREA', 'SELECT'].includes(activeElement?.tagName);
    const isBarcodeField = activeElement === barcodeField.value;
    const isProductSearchField = activeElement === productSearchField.value;

    if ((!isInputField || isBarcodeField || isProductSearchField) && infiniteScrollProducts.value.length > 0) {
      event.preventDefault();

      // Move the highlighted product card left/right through the visible grid
      if (selectedProductIndex.value === -1) {
        selectedProductIndex.value = 0;
      } else if (isArrowLeft) {
        selectedProductIndex.value = Math.max(0, selectedProductIndex.value - 1);
      } else {
        selectedProductIndex.value = Math.min(
          infiniteScrollProducts.value.length - 1,
          selectedProductIndex.value + 1
        );
      }
    }

    return false;
  }

  if (isEnter) {
    if (showSuccessModal.value) {
      event.preventDefault();
      event.stopPropagation();
      event.stopImmediatePropagation();
      printAndClose();
      return false;
    }

    if (showPaymentModal.value) {
      return false;
    }

    // Exact barcode matches take priority over adding the highlighted product card.
    const activeElement = document.activeElement;
    const isInputField = ['INPUT', 'TEXTAREA', 'SELECT'].includes(activeElement?.tagName);
    const isBarcodeField = activeElement === barcodeField.value;
    const isEmptyBarcodeField = isBarcodeField && !barcodeInput.value.trim();
    const isProductSearchField = activeElement === productSearchField.value;

    if (isProductSearchField) {
      const searchTerm = productFilters.value.search.trim();
      const hasBarcodeMatch = props.products.some(
        (product) => String(product.barcode || "").trim() === searchTerm
      );

      if (searchTerm && hasBarcodeMatch) {
        event.preventDefault();
        event.stopPropagation();
        event.stopImmediatePropagation();
        searchBarcode(searchTerm, "browse");
        return false;
      }
    }

    if (
      selectedProductIndex.value !== -1 &&
      (!isInputField || isEmptyBarcodeField || isProductSearchField) &&
      !(isBarcodeField && barcodeInput.value.trim())
    ) {
      const product = infiniteScrollProducts.value[selectedProductIndex.value];
      if (product) {
        event.preventDefault();
        event.stopPropagation();
        event.stopImmediatePropagation();
        addToCart(product);
      }
    }
  }
};


// Focus barcode input on mount
onMounted(() => {
  barcodeField.value?.focus();
  window.addEventListener("keydown", handleKeyDown, true);
  loadHeldBillsFromStorage();

  // Populate the always-visible product grid using the existing filter logic
  filterProducts();
  fillProductGridIfNeeded();
  props.products.forEach((product) => {
    if (!productQuantities.value[product.id]) {
      productQuantities.value[product.id] = 1;
    }
  });

  // Do not set a default customer; keep it empty to show '-- Select Customer --'
});

onUnmounted(() => {
  window.removeEventListener('keydown', handleKeyDown, true);
});
</script>

<style scoped>
select.no-arrow {
  background-image: none !important;
  -webkit-appearance: none;
  -moz-appearance: none;
  appearance: none;
}
select.no-arrow::-ms-expand {
  display: none;
}

.cart-quantity-input {
  appearance: textfield;
  -moz-appearance: textfield;
}

.cart-quantity-input::-webkit-inner-spin-button,
.cart-quantity-input::-webkit-outer-spin-button {
  -webkit-appearance: none;
  margin: 0;
}

/* ===== Modern POS Workspace Layout ===== */
/* The whole page is a fixed h-screen flex column (see template), so this
   workspace fills the remaining height exactly and never causes page scroll.
   Each column/section scrolls internally instead. */
.pos-main-grid {
  display: grid;
  grid-template-columns: 200px minmax(0, 1fr) 520px;
  grid-template-rows: var(--cart-row-height, 520px) minmax(0, 1fr);
  gap: 1rem;
  align-items: stretch;
  min-height: 0;
  overflow: hidden;
}

.category-sidebar-card {
  grid-column: 1;
  grid-row: 1 / 3;
  min-height: 0;
  overflow: hidden;
}

.product-browse-card {
  grid-column: 2;
  grid-row: 1 / 3;
  min-height: 0;
}

/* Cart Items sits above the Order Summary in the right-hand column */
.cart-card {
  grid-column: 3;
  grid-row: 1;
  min-height: 0;
  overflow: hidden;
}

.order-summary-card {
  grid-column: 3;
  grid-row: 2;
  min-height: 0;
  overflow-y: auto;
}

.product-grid-scroll {
  min-height: 0;
}

.product-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(145px, 1fr));
  gap: 0.75rem;
  padding: 0.25rem 0.25rem 0.75rem;
}

/* Category sidebar buttons */
.category-btn {
  width: 100%;
  display: flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.65rem 0.75rem;
  border-radius: 10px;
  font-size: 0.85rem;
  font-weight: 600;
  text-align: left;
  transition: all 0.15s ease;
}
.category-btn-inactive {
  background-color: #fff;
  color: #374151;
  border: 1px solid #e5e7eb;
}
.category-btn-inactive:hover {
  background-color: #eff6ff;
  border-color: #bfdbfe;
  color: #1d4ed8;
}
.category-btn-active {
  background-color: #2563eb;
  color: #fff;
  border: 1px solid #2563eb;
  box-shadow: 0 2px 6px rgba(37, 99, 235, 0.3);
}

/* Product cards */
.product-card {
  position: relative;
  min-height: 84px;
  background: linear-gradient(145deg, #ffffff, #f8fafc);
  border: 1px solid #e2e8f0;
  border-radius: 14px;
  overflow: hidden;
  cursor: pointer;
  box-shadow: 0 2px 7px rgba(15, 23, 42, 0.05);
  transition: transform 0.16s ease, box-shadow 0.16s ease, border-color 0.16s ease, background 0.16s ease;
}
.product-card:hover {
  transform: translateY(-2px);
  box-shadow: 0 8px 18px rgba(15, 23, 42, 0.12);
  border-color: #93c5fd;
}
.product-card:active {
  transform: scale(0.98);
}
.product-card-active {
  border-color: #3b82f6;
  box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.35), 0 5px 14px rgba(37, 99, 235, 0.12);
}
.product-card-selected {
  border-color: #f59e0b;
  box-shadow: 0 0 0 2px rgba(245, 158, 11, 0.45), 0 5px 14px rgba(245, 158, 11, 0.12);
}

.dark .product-browse-card {
  background: #111827;
  border-color: #374151;
}

.dark .product-grid-scroll {
  scrollbar-color: #4b5563 #111827;
}

.dark .product-card {
  background: linear-gradient(145deg, #1f2937, #18212f);
  border-color: #374151;
  box-shadow: 0 3px 10px rgba(0, 0, 0, 0.2);
}

.dark .product-card h4 {
  color: #f9fafb;
}

.dark .product-card:hover {
  background: linear-gradient(145deg, #273548, #1f2937);
  border-color: #60a5fa;
  box-shadow: 0 8px 20px rgba(0, 0, 0, 0.34);
}

.dark .product-card-active {
  background: linear-gradient(145deg, #1e3a5f, #1f2937);
  border-color: #60a5fa;
}

.dark .product-card-selected {
  border-color: #fbbf24;
  box-shadow: 0 0 0 2px rgba(251, 191, 36, 0.42), 0 6px 16px rgba(0, 0, 0, 0.3);
}

@media (max-width: 1399px) {
  .pos-main-grid {
    grid-template-columns: 180px minmax(0, 1fr) 440px;
  }
}

@media (max-width: 1023px) {
  .pos-main-grid {
    grid-template-columns: 1fr;
    grid-template-rows: auto auto auto auto;
    overflow-y: auto;
  }
  .category-sidebar-card {
    grid-column: 1;
    grid-row: 1;
    max-height: 220px;
    min-height: 0;
  }
  .category-list {
    display: flex;
    flex-wrap: nowrap;
    overflow-x: auto;
    overflow-y: hidden;
    gap: 0.5rem;
  }
  .category-btn {
    width: auto;
    white-space: nowrap;
    flex-shrink: 0;
  }
  .product-browse-card {
    grid-column: 1;
    grid-row: 2;
  }
  .cart-card {
    grid-column: 1;
    grid-row: 3;
  }
  .order-summary-card {
    grid-column: 1;
    grid-row: 4;
  }
  .product-grid-scroll {
    max-height: 50vh;
  }
}
</style>
