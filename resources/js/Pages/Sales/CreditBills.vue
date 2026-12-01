<script setup>
import AppLayout from "@/Layouts/AppLayout.vue";
import Modal from "@/Components/Modal.vue";
import { Head, Link, router, usePage } from "@inertiajs/vue3";
import { computed, ref } from "vue";

const props = defineProps({
  customers: Array,
  filters: Object,
  currencySymbol: Object,
});

const page = usePage();
const currency = computed(() => props.currencySymbol?.currency || page.props.currency || "Rs.");
const search = ref(props.filters?.search || "");
const selectedCustomerId = ref(props.customers?.[0]?.id || null);
const showPayModal = ref(false);
const showHistoryModal = ref(false);
const selectedInvoice = ref(null);
const paymentAmount = ref("");
const paymentDate = ref(new Date().toISOString().slice(0, 10));
const processing = ref(false);
const deletingInvoiceId = ref(null);

const selectedCustomer = computed(() =>
  props.customers.find((customer) => customer.id === selectedCustomerId.value) || null
);

const isInvoicePaid = (invoice) => Number(invoice.balance || 0) <= 0.00001;

const searchCustomers = () => {
  router.get(route("sales.credit-bills"), { search: search.value }, {
    preserveState: true,
    replace: true,
  });
};

const openPayModal = (invoice) => {
  selectedInvoice.value = invoice;
  paymentAmount.value = Number(invoice.balance || 0).toFixed(2);
  paymentDate.value = new Date().toISOString().slice(0, 10);
  showPayModal.value = true;
};

const openHistoryModal = (invoice) => {
  selectedInvoice.value = invoice;
  showHistoryModal.value = true;
};

const submitPayment = () => {
  const amount = Number(paymentAmount.value);
  const balance = Number(selectedInvoice.value?.balance || 0);

  if (!amount || amount <= 0) {
    alert("Please enter a valid payment amount.");
    return;
  }
  if (amount > balance) {
    alert("Payment amount cannot exceed the invoice balance.");
    return;
  }

  processing.value = true;
  router.post(route("sales.credit-bills.pay"), {
    sale_id: selectedInvoice.value.id,
    amount,
    payment_date: paymentDate.value,
  }, {
    preserveScroll: true,
    onSuccess: () => {
      showPayModal.value = false;
      selectedInvoice.value = null;
      processing.value = false;
    },
    onError: () => {
      processing.value = false;
    },
    onFinish: () => {
      processing.value = false;
    },
  });
};

const deleteCompletedInvoice = (invoice) => {
  if (!confirm(`Delete fully paid invoice ${invoice.invoice_no}? This cannot be undone.`)) {
    return;
  }

  deletingInvoiceId.value = invoice.id;
  router.delete(route("sales.credit-bills.destroy", invoice.id), {
    preserveScroll: true,
    onFinish: () => {
      deletingInvoiceId.value = null;
    },
  });
};

const formatMoney = (value) => Number(value || 0).toFixed(2);
</script>

<template>
  <AppLayout>
    <Head title="Credit Bills" />

    <div class="min-h-screen bg-gray-50 p-4 sm:p-6">
      <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <div>
          <h1 class="text-2xl sm:text-3xl font-bold text-gray-900">Credit Bills</h1>
          <p class="text-sm text-gray-500 mt-1">Customer credit invoices and partial payments</p>
        </div>
        <Link
          :href="route('dashboard')"
          class="px-4 py-2 rounded-lg border border-gray-300 bg-white text-sm font-semibold text-gray-700 hover:bg-gray-50"
        >
          ← Back
        </Link>
      </div>

      <div class="mb-4 flex gap-2 max-w-xl">
        <input
          v-model="search"
          type="text"
          placeholder="Search customer name or phone..."
          class="flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500"
          @keyup.enter="searchCustomers"
        />
        <button
          type="button"
          @click="searchCustomers"
          class="px-4 py-2 rounded-lg bg-blue-600 text-white text-sm font-semibold hover:bg-blue-700"
        >
          Search
        </button>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-[320px_minmax(0,1fr)] gap-4">
        <div class="rounded-xl border border-gray-200 bg-white shadow-sm overflow-hidden">
          <div class="px-4 py-3 border-b border-gray-200 bg-gray-50">
            <h2 class="font-bold text-gray-800">Customers with Credit</h2>
            <p class="text-xs text-gray-500">{{ customers.length }} customer(s)</p>
          </div>

          <div class="max-h-[70vh] overflow-y-auto divide-y divide-gray-100">
            <button
              v-for="customer in customers"
              :key="customer.id"
              type="button"
              @click="selectedCustomerId = customer.id"
              :class="[
                'w-full px-4 py-3 text-left transition',
                selectedCustomerId === customer.id
                  ? 'bg-blue-50 border-l-4 border-blue-600'
                  : 'hover:bg-gray-50 border-l-4 border-transparent',
              ]"
            >
              <div class="flex justify-between gap-3">
                <div class="min-w-0">
                  <p class="font-bold text-gray-900 truncate">{{ customer.name }}</p>
                  <p class="text-xs text-gray-500">{{ customer.phone_number || "No phone" }}</p>
                </div>
                <div class="text-right shrink-0">
                  <p class="text-xs text-gray-500">{{ customer.invoice_count }} invoice(s)</p>
                  <p class="font-bold text-red-600">{{ currency }} {{ formatMoney(customer.outstanding) }}</p>
                </div>
              </div>
            </button>

            <div v-if="customers.length === 0" class="px-4 py-10 text-center text-sm text-gray-500">
              No outstanding credit bills found
            </div>
          </div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white shadow-sm overflow-hidden">
          <div v-if="selectedCustomer" class="px-5 py-4 border-b border-gray-200 bg-gray-50 flex flex-wrap justify-between gap-3">
            <div>
              <h2 class="text-lg font-bold text-gray-900">{{ selectedCustomer.name }}</h2>
              <p class="text-sm text-gray-500">{{ selectedCustomer.phone_number || "No phone number" }}</p>
            </div>
            <div class="text-right">
              <p class="text-xs text-gray-500">Total Outstanding</p>
              <p class="text-xl font-bold text-red-600">{{ currency }} {{ formatMoney(selectedCustomer.outstanding) }}</p>
            </div>
          </div>

          <div v-if="selectedCustomer" class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead class="bg-gray-100 border-b border-gray-200">
                <tr>
                  <th class="px-4 py-3 text-left font-semibold text-gray-700">Invoice</th>
                  <th class="px-4 py-3 text-left font-semibold text-gray-700">Sale Date</th>
                  <th class="px-4 py-3 text-right font-semibold text-gray-700">Bill Amount</th>
                  <th class="px-4 py-3 text-right font-semibold text-gray-700">Paid</th>
                  <th class="px-4 py-3 text-right font-semibold text-gray-700">Balance</th>
                  <th class="px-4 py-3 text-center font-semibold text-gray-700">Status</th>
                  <th class="px-4 py-3 text-right font-semibold text-gray-700">Action</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100">
                <tr v-for="invoice in selectedCustomer.invoices" :key="invoice.id" class="hover:bg-gray-50">
                  <td class="px-4 py-3 font-bold text-blue-700">{{ invoice.invoice_no }}</td>
                  <td class="px-4 py-3 text-gray-600">{{ invoice.sale_date }}</td>
                  <td class="px-4 py-3 text-right font-semibold">{{ currency }} {{ formatMoney(invoice.net_amount) }}</td>
                  <td class="px-4 py-3 text-right text-green-700">{{ currency }} {{ formatMoney(invoice.paid_amount) }}</td>
                  <td class="px-4 py-3 text-right font-bold text-red-600">{{ currency }} {{ formatMoney(invoice.balance) }}</td>
                  <td class="px-4 py-3 text-center">
                    <span
                      :class="isInvoicePaid(invoice)
                        ? 'bg-green-100 text-green-700'
                        : (invoice.paid_amount > 0
                          ? 'bg-amber-100 text-amber-700'
                          : 'bg-red-100 text-red-700')"
                      class="inline-block rounded-full px-2.5 py-1 text-xs font-bold"
                    >
                      {{ isInvoicePaid(invoice)
                        ? "Paid"
                        : (invoice.paid_amount > 0 ? "Partial" : "Unpaid") }}
                    </span>
                  </td>
                  <td class="px-4 py-3 text-right">
                    <div class="flex justify-end gap-2">
                      <button
                        type="button"
                        @click="openHistoryModal(invoice)"
                        class="rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-bold text-blue-700 hover:bg-blue-100"
                      >
                        View
                      </button>
                      <button
                        v-if="!isInvoicePaid(invoice)"
                        type="button"
                        @click="openPayModal(invoice)"
                        class="rounded-lg bg-green-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-green-700"
                      >
                        Pay
                      </button>
                      <button
                        v-else
                        type="button"
                        :disabled="deletingInvoiceId === invoice.id"
                        @click="deleteCompletedInvoice(invoice)"
                        class="rounded-lg bg-red-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50"
                      >
                        {{ deletingInvoiceId === invoice.id ? "Deleting..." : "Delete" }}
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div v-else class="px-6 py-16 text-center text-gray-500">
            Select a customer to view credit invoices
          </div>
        </div>
      </div>
    </div>

    <Modal :show="showPayModal" @close="showPayModal = false" max-width="md">
      <div v-if="selectedInvoice" class="p-6 bg-white">
        <div class="mb-5">
          <h2 class="text-xl font-bold text-gray-900">Pay Credit Invoice</h2>
          <p class="text-sm text-gray-500">{{ selectedInvoice.invoice_no }} · {{ selectedCustomer?.name }}</p>
        </div>

        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 flex justify-between">
          <span class="text-sm font-semibold text-red-700">Outstanding Balance</span>
          <span class="font-bold text-red-700">{{ currency }} {{ formatMoney(selectedInvoice.balance) }}</span>
        </div>

        <div class="space-y-4">
          <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">Payment Amount</label>
            <input
              v-model="paymentAmount"
              type="number"
              min="0.01"
              :max="selectedInvoice.balance"
              step="0.01"
              class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-gray-900 focus:border-green-500 focus:ring-2 focus:ring-green-500"
            />
          </div>

          <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">Payment Date</label>
            <input
              v-model="paymentDate"
              type="date"
              class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-gray-900 focus:border-green-500 focus:ring-2 focus:ring-green-500"
            />
          </div>
        </div>

        <div class="mt-6 flex justify-end gap-2">
          <button
            type="button"
            @click="showPayModal = false"
            class="px-4 py-2 rounded-lg border border-gray-300 text-sm font-semibold text-gray-700 hover:bg-gray-50"
          >
            Cancel
          </button>
          <button
            type="button"
            :disabled="processing"
            @click="submitPayment"
            class="px-5 py-2 rounded-lg bg-green-600 text-sm font-bold text-white hover:bg-green-700 disabled:opacity-50"
          >
            {{ processing ? "Processing..." : "Record Payment" }}
          </button>
        </div>
      </div>
    </Modal>

    <Modal :show="showHistoryModal" @close="showHistoryModal = false" max-width="lg">
      <div v-if="selectedInvoice" class="bg-white p-6">
        <div class="mb-5">
          <h2 class="text-xl font-bold text-gray-900">Payment History</h2>
          <p class="text-sm text-gray-500">
            {{ selectedInvoice.invoice_no }} · {{ selectedCustomer?.name }}
          </p>
        </div>

        <div class="mb-4 grid grid-cols-2 gap-3">
          <div class="rounded-lg bg-gray-50 p-3">
            <p class="text-xs text-gray-500">Bill Amount</p>
            <p class="font-bold text-gray-900">{{ currency }} {{ formatMoney(selectedInvoice.net_amount) }}</p>
          </div>
          <div class="rounded-lg bg-green-50 p-3">
            <p class="text-xs text-gray-500">Paid</p>
            <p class="font-bold text-green-700">{{ currency }} {{ formatMoney(selectedInvoice.paid_amount) }}</p>
          </div>
        </div>

        <div class="max-h-72 overflow-y-auto rounded-lg border border-gray-200">
          <table class="w-full text-sm">
            <thead class="sticky top-0 bg-gray-100">
              <tr>
                <th class="px-4 py-3 text-left font-semibold text-gray-700">Date</th>
                <th class="px-4 py-3 text-left font-semibold text-gray-700">Payment Type</th>
                <th class="px-4 py-3 text-right font-semibold text-gray-700">Amount</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="payment in selectedInvoice.payments" :key="payment.id">
                <td class="px-4 py-3 text-gray-600">{{ payment.payment_date || "—" }}</td>
                <td class="px-4 py-3 text-gray-600">{{ payment.method }}</td>
                <td class="px-4 py-3 text-right font-semibold text-green-700">
                  {{ currency }} {{ formatMoney(payment.amount) }}
                </td>
              </tr>
              <tr v-if="!selectedInvoice.payments?.length">
                <td colspan="3" class="px-4 py-8 text-center text-gray-500">
                  No payments have been recorded for this invoice.
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="mt-5 flex justify-end">
          <button
            type="button"
            @click="showHistoryModal = false"
            class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50"
          >
            Close
          </button>
        </div>
      </div>
    </Modal>
  </AppLayout>
</template>
