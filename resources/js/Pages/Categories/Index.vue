<template>
  <AppLayout>
    <!-- Main Container -->
    <div class="min-h-screen bg-gradient-to-br from-gray-50 to-blue-50 p-6 dark:from-gray-900 dark:to-gray-950">
      <!-- Header Section with Navigation and Actions -->
      <div class="flex items-center justify-between mb-8">
        <div class="flex items-center gap-4">
          <!-- Back to Dashboard Button -->
          <button
            @click="$inertia.visit(route('dashboard'))"
            class="px-6 py-2.5 rounded-[5px] font-medium text-sm bg-white text-gray-700 hover:bg-gray-50 border border-gray-200 hover:border-gray-300 transition-all duration-200"
          >
            ← {{ $t('common.back') }}
          </button>
          <h1 class="text-4xl font-bold text-gray-800">{{ $t('categories.title') }}</h1>
        </div>
        <!-- Add New Category Button -->
        <button
          @click="openCreateModal"
          class="px-6 py-2.5 rounded-[5px] font-medium text-sm bg-blue-600 text-white shadow-lg hover:bg-blue-700 hover:shadow-xl hover:scale-105 transition-all duration-300"
        >
          + {{ $t('categories.add') }}
        </button>
      </div>

      <!-- Live Search -->
      <div class="mb-4">
        <div class="relative max-w-xl">
          <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-gray-500">
            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M10.8 18a7.2 7.2 0 100-14.4 7.2 7.2 0 000 14.4z" />
            </svg>
          </span>
          <input
            v-model="search"
            type="text"
            :placeholder="$t('common.search')"
            class="w-full rounded-[8px] border border-gray-300 bg-white py-2.5 pl-10 pr-4 text-sm text-gray-800 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500"
          />
        </div>
      </div>

      <!-- Categories Table Container -->
      <div
        class="bg-white rounded-2xl border border-gray-200 p-6"
      >
        <table class="w-full text-left border-collapse">
          <!-- Table Header -->
          <thead>
            <tr class="border-b-2 border-blue-600">
              <th class="px-4 py-3 text-blue-600 font-semibold text-sm">{{ $t('fields.number') }}</th>
              <th class="px-4 py-3 text-blue-600 font-semibold text-sm">{{ $t('fields.name') }}</th>
              <th class="px-4 py-3 text-blue-600 font-semibold text-sm">{{ $t('fields.code') }}</th>
              <th class="px-4 py-3 text-blue-600 font-semibold text-sm">{{ $t('fields.name') }}</th>
              <th class="px-4 py-3 text-blue-600 font-semibold text-sm text-center">
                {{ $t('fields.status') }}
              </th>
              <th class="px-4 py-3 text-blue-600 font-semibold text-sm text-center">
                {{ $t('common.actions') }}
              </th>
            </tr>
          </thead>
          <!-- Table Body - Category Rows -->
          <tbody>
            <tr
              v-for="(category, index) in categories.data"
              :key="category.id"
              class="border-b border-gray-200 hover:bg-blue-50/50 transition-colors duration-200"
            >
              <!-- Sequential ID -->
              <td class="px-4 py-4">
                <span
                  class="inline-flex items-center justify-center w-8 h-8 rounded-[10px] bg-blue-100 text-blue-700 font-bold text-sm"
                >
                  {{ (categories.current_page - 1) * categories.per_page + index + 1 }}
                </span>
              </td>
              <!-- Category Name -->
              <td class="px-4 py-4">
                <div class="font-semibold text-gray-900">{{ category.name }}</div>
              </td>
              <!-- Category Code -->
              <td class="px-4 py-4">
                <div class="text-sm text-gray-700">{{ category.category_code || '-' }}</div>
              </td>
              <!-- Parent Category -->
              <td class="px-4 py-4">
                <div class="text-sm text-gray-700">{{ category.hierarchy_string || '-' }}</div>
              </td>
              <!-- Category Status Badge -->
              <td class="px-4 py-4 text-center">
                <span
                  :class="{
                    'bg-red-500/90 text-white px-4 py-1.5 rounded-[5px] font-medium text-xs shadow-md':
                      category.status == 0,
                    'bg-green-500/90 text-white px-4 py-1.5 rounded-[5px] font-medium text-xs shadow-md':
                      category.status == 1,
                    'bg-blue-500/90 text-white px-4 py-1.5 rounded-[5px] font-medium text-xs shadow-md':
                      category.status == 2,
                  }"
                >
                  {{
                    category.status == 1
                      ? $t('fields.active')
                      : category.status == 0
                      ? $t('fields.inactive')
                      : "Default"
                  }}
                </span>
              </td>
              <!-- Action Buttons -->
              <td class="px-4 py-4">
                <div class="flex gap-2 justify-center">
                  <button
                    @click="openEditModal(category)"
                    :disabled="category.status == 2"
                    :class="[
                      'px-4 py-2 text-xs font-medium rounded-[5px] transition-all duration-300',
                      category.status == 2
                        ? 'bg-gray-400 text-gray-200 cursor-not-allowed opacity-50'
                        : 'text-white bg-blue-600 hover:bg-blue-700 hover:shadow-lg hover:scale-105',
                    ]"
                  >
                    {{ $t('common.edit') }}
                  </button>
                  <button
                    @click="openDeleteModal(category)"
                    :disabled="category.status == 2"
                    :class="[
                      'px-4 py-2 text-xs font-medium rounded-[5px] transition-all duration-300',
                      category.status == 2
                        ? 'bg-gray-400 text-gray-200 cursor-not-allowed opacity-50'
                        : 'text-white bg-red-600 hover:bg-red-700 hover:shadow-lg hover:scale-105',
                    ]"
                  >
                    {{ $t('common.delete') }}
                  </button>
                </div>
              </td>
            </tr>
            <!-- Empty State Message -->
            <tr v-if="!categories.data || categories.data.length === 0">
              <td colspan="6" class="px-6 py-8 text-center text-gray-500 font-medium">
                {{ $t('categories.no_categories') }}
              </td>
            </tr>
          </tbody>
        </table>

        <!-- Pagination -->
        <div class="flex items-center justify-between px-6 py-4 mt-4" v-if="categories.links">
          <div class="text-sm text-gray-600 font-medium">
            {{ $t('common.showing') }} {{ categories.from }} {{ $t('common.of') }} {{ categories.total }} {{ $t('common.results') }}
          </div>
          <div class="flex space-x-2">
            <button
              v-for="link in categories.links"
              :key="link.label"
              @click="link.url ? router.visit(link.url) : null"
              :disabled="!link.url"
              :class="[
                'px-3 py-1 rounded-[5px] text-xs font-medium transition-all duration-300',
                link.active
                  ? 'bg-blue-600 text-white shadow-md'
                  : link.url
                  ? 'bg-blue-100 text-blue-700 hover:bg-blue-200 hover:shadow-md'
                  : 'bg-gray-200 text-gray-400 cursor-not-allowed'
              ]"
              v-html="link.label"
            ></button>
          </div>
        </div>
      </div>
    </div>

    <!-- Create Modal -->
    <CategoryCreateModal v-model:open="isCreateModalOpen" :categories="categories.data" />

    <!-- Edit Modal -->
    <CategoryEditModal
      v-model:open="isEditModalOpen"
      :category="selectedCategory"
      :categories="categories.data"
      v-if="selectedCategory"
    />

    <!-- Delete Modal -->
    <CategoryDeleteModal
      v-model:open="isDeleteModalOpen"
      :category="selectedCategoryForDelete"
      v-if="selectedCategoryForDelete"
    />
  </AppLayout>
</template>

<script setup>
/**
 * Categories Index Component Script
 *
 * Manages the categories listing page with modal-based CRUD operations
 * Handles category viewing, editing, and creation
 */

import { onUnmounted, ref, watch } from "vue";
import { router } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";

import CategoryCreateModal from "./Components/CategoryCreateModal.vue";
import CategoryEditModal from "./Components/CategoryEditModal.vue";
import CategoryDeleteModal from "./Components/CategoryDeleteModal.vue";

useI18n();

/**
 * Component Props
 * All data passed from CategoryController
 */
const props = defineProps({
  categories: {
    type: Object,
    required: true,
  },
  filters: {
    type: Object,
    default: () => ({}),
  },
});

/**
 * Reactive State Variables
 *
 * Modal visibility states for each operation
 * Selected category references for edit operations
 */
const isCreateModalOpen = ref(false);
const isEditModalOpen = ref(false);
const isDeleteModalOpen = ref(false);
const selectedCategory = ref(null);
const selectedCategoryForDelete = ref(null);
const search = ref(props.filters?.search || "");
let searchDebounceTimer = null;

watch(search, (value) => {
  if (searchDebounceTimer) {
    clearTimeout(searchDebounceTimer);
  }

  searchDebounceTimer = setTimeout(() => {
    router.get(
      route("categories.index"),
      { search: value || undefined },
      {
        preserveState: true,
        replace: true,
      }
    );
  }, 300);
});

onUnmounted(() => {
  if (searchDebounceTimer) {
    clearTimeout(searchDebounceTimer);
  }
});

/**
 * Open Create Category Modal
 * Opens empty form for new category creation
 */
const openCreateModal = () => {
  isCreateModalOpen.value = true;
};

/**
 * Open Edit Category Modal
 * Loads category data into edit form
 * Also logs the edit activity to activity_logs table
 *
 * @param {Object} category - Category object to edit
 */
const openEditModal = (category) => {
  selectedCategory.value = category;
  isEditModalOpen.value = true;
};

/**
 * Open Delete Category Modal
 *
 * @param {Object} category - Category object to delete
 */
const openDeleteModal = (category) => {
  if (!category || !category.id || category.status == 2) {
    return;
  }
  selectedCategoryForDelete.value = category;
  isDeleteModalOpen.value = true;
};
</script>
