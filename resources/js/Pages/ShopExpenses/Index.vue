<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
  expenses: Object,
  totalExpenses: String,
  expenseReasons: Array,
  filters: Object,
  defaultFilters: Object,
  today: String,
  currency: String,
});

const page = usePage();
const startDate = ref(props.filters.start_date);
const endDate = ref(props.filters.end_date);
const reasonFilter = ref(props.filters.expense_reason || '');
const editingExpense = ref(null);
const predefinedReasons = [
  'Utility Bills',
  'Staff Tea & Meals',
  'Transport & Fuel',
  'Stationery & Packaging',
  'Shop Maintenance',
  'Salary & Advance',
  'Other',
];

const form = useForm({
  expense_date: props.today,
  expense_reason: '',
  other_reason: '',
  amount: '',
  description: '',
});

const applyFilters = () => {
  router.get(route('shop-expenses.index'), {
    start_date: startDate.value,
    end_date: endDate.value,
    expense_reason: reasonFilter.value,
  }, {
    preserveState: true,
    preserveScroll: true,
  });
};

const resetFilters = () => {
  startDate.value = props.defaultFilters.start_date;
  endDate.value = props.defaultFilters.end_date;
  reasonFilter.value = '';
  applyFilters();
};

const resetForm = () => {
  editingExpense.value = null;
  form.reset();
  form.expense_date = props.today;
  form.expense_reason = '';
  form.other_reason = '';
};

const submitForm = () => {
  const options = { onSuccess: resetForm };

  if (editingExpense.value) {
    form.put(route('shop-expenses.update', editingExpense.value.id), options);
  } else {
    form.post(route('shop-expenses.store'), options);
  }
};

const editExpense = (expense) => {
  editingExpense.value = expense;
  const isPredefined = predefinedReasons.includes(expense.expense_reason)
    && expense.expense_reason !== 'Other';
  form.clearErrors();
  form.expense_date = expense.expense_date;
  form.expense_reason = isPredefined ? expense.expense_reason : 'Other';
  form.other_reason = isPredefined ? '' : expense.expense_reason;
  form.amount = expense.amount;
  form.description = expense.description || '';
};

const deleteExpense = (expense) => {
  if (!window.confirm(`Delete the ${expense.expense_reason} expense?`)) return;

  router.delete(route('shop-expenses.destroy', expense.id), {
    preserveScroll: true,
    onSuccess: () => {
      if (editingExpense.value?.id === expense.id) resetForm();
    },
  });
};
</script>

<template>
  <Head title="Shop Expenses" />

  <AppLayout>
    <div class="min-h-screen bg-gray-50 p-4 sm:p-6">
      <div class="mx-auto max-w-7xl space-y-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
          <div class="flex items-center gap-3">
            <Link
              :href="route('dashboard')"
              class="rounded-lg border border-gray-200 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
            >
              ← Dashboard
            </Link>
            <div>
              <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">Shop / Company Expenses</h1>
              <p class="mt-1 text-sm text-gray-500">Record and review operating expenses.</p>
            </div>
          </div>
        </div>

        <div
          v-if="page.props.flash?.success"
          role="status"
          class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800"
        >
          {{ page.props.flash.success }}
        </div>

        <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
          <div class="mb-4 flex items-center justify-between gap-3">
            <h2 class="text-lg font-semibold text-gray-900">
              {{ editingExpense ? 'Edit Expense' : 'Add Expense' }}
            </h2>
            <button
              v-if="editingExpense"
              type="button"
              class="text-sm font-medium text-gray-600 hover:text-gray-900"
              @click="resetForm"
            >
              Cancel edit
            </button>
          </div>

          <form class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3" @submit.prevent="submitForm">
            <div>
              <label for="expense-date" class="mb-1 block text-sm font-medium text-gray-700">Date</label>
              <input
                id="expense-date"
                v-model="form.expense_date"
                type="date"
                required
                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-blue-500 focus:ring-blue-500"
              />
              <p v-if="form.errors.expense_date" class="mt-1 text-sm text-red-600">{{ form.errors.expense_date }}</p>
            </div>

            <div>
              <label for="expense-reason" class="mb-1 block text-sm font-medium text-gray-700">Expense Reason</label>
              <select
                id="expense-reason"
                v-model="form.expense_reason"
                required
                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-blue-500 focus:ring-blue-500"
              >
                <option value="" disabled>Select a reason</option>
                <option v-for="reason in predefinedReasons" :key="reason" :value="reason">
                  {{ reason }}
                </option>
              </select>
              <p v-if="form.errors.expense_reason" class="mt-1 text-sm text-red-600">{{ form.errors.expense_reason }}</p>
            </div>

            <div v-if="form.expense_reason === 'Other'">
              <label for="other-reason" class="mb-1 block text-sm font-medium text-gray-700">Custom Reason</label>
              <input
                id="other-reason"
                v-model="form.other_reason"
                type="text"
                maxlength="150"
                required
                placeholder="Enter expense reason"
                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-blue-500 focus:ring-blue-500"
              />
              <p v-if="form.errors.other_reason" class="mt-1 text-sm text-red-600">{{ form.errors.other_reason }}</p>
            </div>

            <div>
              <label for="expense-amount" class="mb-1 block text-sm font-medium text-gray-700">Amount</label>
              <input
                id="expense-amount"
                v-model="form.amount"
                type="number"
                min="0.01"
                max="9999999999.99"
                step="0.01"
                required
                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-blue-500 focus:ring-blue-500"
              />
              <p v-if="form.errors.amount" class="mt-1 text-sm text-red-600">{{ form.errors.amount }}</p>
            </div>

            <div class="sm:col-span-2 lg:col-span-3">
              <label for="expense-description" class="mb-1 block text-sm font-medium text-gray-700">Note / Description (optional)</label>
              <textarea
                id="expense-description"
                v-model="form.description"
                rows="2"
                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-blue-500 focus:ring-blue-500"
              ></textarea>
              <p v-if="form.errors.description" class="mt-1 text-sm text-red-600">{{ form.errors.description }}</p>
            </div>

            <div class="flex gap-2 sm:col-span-2 lg:col-span-3">
              <button
                type="submit"
                :disabled="form.processing"
                class="rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-60"
              >
                {{ form.processing ? 'Saving…' : editingExpense ? 'Update Expense' : 'Save Expense' }}
              </button>
              <button
                v-if="editingExpense"
                type="button"
                class="rounded-lg border border-gray-300 px-5 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50"
                @click="resetForm"
              >
                Cancel
              </button>
            </div>
          </form>
        </section>

        <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
          <div class="flex flex-col gap-4 border-b border-gray-200 p-5 lg:flex-row lg:items-end lg:justify-between">
            <div>
              <p class="text-sm font-medium text-gray-500">Total Expenses</p>
              <p class="mt-1 text-2xl font-bold text-red-700">{{ currency }} {{ totalExpenses }}</p>
            </div>
            <form class="flex flex-wrap items-end gap-2" @submit.prevent="applyFilters">
              <div>
                <label for="filter-start-date" class="mb-1 block text-xs font-medium text-gray-600">From</label>
                <input id="filter-start-date" v-model="startDate" type="date" class="rounded-lg border border-gray-300 px-3 py-2 text-sm" />
              </div>
              <div>
                <label for="filter-end-date" class="mb-1 block text-xs font-medium text-gray-600">To</label>
                <input id="filter-end-date" v-model="endDate" type="date" class="rounded-lg border border-gray-300 px-3 py-2 text-sm" />
              </div>
              <div>
                <label for="filter-reason" class="mb-1 block text-xs font-medium text-gray-600">Reason</label>
                <select id="filter-reason" v-model="reasonFilter" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">
                  <option value="">All reasons</option>
                  <option v-for="reason in expenseReasons" :key="reason" :value="reason">{{ reason }}</option>
                </select>
              </div>
              <button type="submit" class="rounded-lg bg-gray-800 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-900">Apply</button>
              <button type="button" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50" @click="resetFilters">Reset</button>
            </form>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full min-w-[850px]">
              <thead class="bg-gray-50">
                <tr class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                  <th class="px-5 py-3">Date</th>
                  <th class="px-5 py-3">Expense Reason</th>
                  <th class="px-5 py-3">Description</th>
                  <th class="px-5 py-3 text-right">Amount</th>
                  <th class="px-5 py-3">Added By</th>
                  <th class="px-5 py-3 text-right">Actions</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100">
                <tr v-for="expense in expenses.data" :key="expense.id" class="text-sm text-gray-700 hover:bg-gray-50">
                  <td class="whitespace-nowrap px-5 py-3">{{ expense.expense_date }}</td>
                  <td class="px-5 py-3 font-medium text-gray-900">{{ expense.expense_reason }}</td>
                  <td class="max-w-xs truncate px-5 py-3">{{ expense.description || '—' }}</td>
                  <td class="whitespace-nowrap px-5 py-3 text-right font-semibold text-red-700">{{ currency }} {{ expense.amount }}</td>
                  <td class="px-5 py-3">{{ expense.added_by || '—' }}</td>
                  <td class="whitespace-nowrap px-5 py-3 text-right">
                    <button type="button" class="mr-3 font-medium text-blue-700 hover:text-blue-900" @click="editExpense(expense)">Edit</button>
                    <button type="button" class="font-medium text-red-700 hover:text-red-900" @click="deleteExpense(expense)">Delete</button>
                  </td>
                </tr>
                <tr v-if="expenses.data.length === 0">
                  <td colspan="6" class="px-5 py-10 text-center text-sm text-gray-500">No shop expenses match the selected filters.</td>
                </tr>
              </tbody>
            </table>
          </div>

          <div v-if="expenses.links?.length > 3" class="flex flex-wrap justify-end gap-2 border-t border-gray-200 px-5 py-4">
            <template v-for="(link, index) in expenses.links" :key="index">
              <button
                v-if="link.url"
                type="button"
                v-html="link.label"
                :class="[
                  'rounded border px-3 py-1.5 text-sm',
                  link.active ? 'border-blue-600 bg-blue-600 text-white' : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50',
                ]"
                @click="router.visit(link.url, { preserveState: true, preserveScroll: true })"
              ></button>
              <span v-else class="rounded border border-gray-200 px-3 py-1.5 text-sm text-gray-400" v-html="link.label"></span>
            </template>
          </div>
        </section>
      </div>
    </div>
  </AppLayout>
</template>
