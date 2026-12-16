<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';

const props = defineProps({
    appName: {
        type: String,
        required: true,
    },
    user: {
        type: Object,
        required: true,
    },
    budget: {
        type: Object,
        required: true,
    },
    categories: {
        type: Array,
        required: true,
    },
});

const currencies = [
    { code: 'ZAR', label: 'R (ZAR)' },
    { code: 'USD', label: '$ (USD)' },
    { code: 'EUR', label: '€ (EUR)' },
    { code: 'GBP', label: '£ (GBP)' },
];

let rowSequence = 0;
const createRowKey = () => `new-${Date.now()}-${rowSequence++}`;
const mapEntry = (entry) => ({
    key: entry.id === null || entry.id === undefined ? createRowKey() : `entry-${entry.id}`,
    name: entry.name ?? '',
    category_id: entry.category_id === null || entry.category_id === undefined
        ? null
        : Number(entry.category_id),
    budgeted_amount: entry.budgeted_amount ?? '',
    actual_amount: entry.actual_amount ?? '',
});
const form = useForm({
    currency: props.budget.currency,
    income: props.budget.income.map(mapEntry),
    expenses: props.budget.expenses.map(mapEntry),
});

const selectedMonth = ref(props.budget.month);
const frozenGroups = reactive({});
const selectedCategory = ref(props.categories[0]?.id ?? null);
const saveStatus = ref('saved');
const undoNotice = ref('');
const csvText = ref('');
const showCsv = ref(false);
const calculatorOpen = ref(false);
const calculatorTitle = ref('');
const calculatorExpression = ref('');
const calculatorError = ref('');
const calculatorTarget = ref(null);
const calculatorInput = ref(null);
const summarySentinel = ref(null);
const showStickySummary = ref(false);
let saveTimer;
let undoTimer;
let savePending = false;
let summaryObserver;

const numeric = (value) => {
    const parsed = Number.parseFloat(String(value ?? '').replace(/,/g, ''));

    return Number.isFinite(parsed) ? parsed : 0;
};
const total = (rows, field) => rows.reduce((sum, row) => sum + numeric(row[field]), 0);
const calculatorKeys = [
    '7', '8', '9', '÷',
    '4', '5', '6', '×',
    '1', '2', '3', '−',
    '(', '0', ')', '+',
    '.', 'Clear', 'Backspace', '=',
];

function calculateExpression(expression) {
    const normalizedExpression = expression
        .replace(/×/g, '*')
        .replace(/÷/g, '/')
        .replace(/−/g, '-')
        .trim();

    if (!normalizedExpression) {
        throw new Error('Enter a calculation first.');
    }

    const tokens = [];
    const tokenPattern = /\s*(\d+(?:\.\d*)?|\.\d+|[()+\-*/])/y;
    let tokenPosition = 0;

    while (tokenPosition < normalizedExpression.length) {
        tokenPattern.lastIndex = tokenPosition;
        const token = tokenPattern.exec(normalizedExpression);

        if (!token) {
            throw new Error('Use numbers, parentheses, and basic arithmetic operators.');
        }

        tokens.push(token[1]);
        tokenPosition = tokenPattern.lastIndex;
    }

    let currentToken = 0;

    function parsePrimary() {
        const token = tokens[currentToken];

        if (token === '+' || token === '-') {
            currentToken += 1;
            const value = parsePrimary();

            return token === '-' ? -value : value;
        }

        if (token === '(') {
            currentToken += 1;
            const value = parseExpression();

            if (tokens[currentToken] !== ')') {
                throw new Error('Close the parentheses to finish the calculation.');
            }

            currentToken += 1;

            return value;
        }

        if (token === undefined || !/^(?:\d+(?:\.\d*)?|\.\d+)$/.test(token)) {
            throw new Error('Enter a valid number.');
        }

        currentToken += 1;

        return Number(token);
    }

    function parseTerm() {
        let value = parsePrimary();

        while (tokens[currentToken] === '*' || tokens[currentToken] === '/') {
            const operator = tokens[currentToken];
            currentToken += 1;
            const nextValue = parsePrimary();

            if (operator === '/' && nextValue === 0) {
                throw new Error('Cannot divide by zero.');
            }

            value = operator === '*' ? value * nextValue : value / nextValue;
        }

        return value;
    }

    function parseExpression() {
        let value = parseTerm();

        while (tokens[currentToken] === '+' || tokens[currentToken] === '-') {
            const operator = tokens[currentToken];
            currentToken += 1;
            const nextValue = parseTerm();
            value = operator === '+' ? value + nextValue : value - nextValue;
        }

        return value;
    }

    const result = parseExpression();

    if (currentToken !== tokens.length) {
        throw new Error('Check the calculation and try again.');
    }

    if (!Number.isFinite(result)) {
        throw new Error('The result is too large to use.');
    }

    return Math.round((result + Number.EPSILON) * 100) / 100;
}

let calculatorOpener = null;

function openCalculator(row, field, title) {
    calculatorOpener = document.activeElement;
    calculatorTarget.value = { row, field };
    calculatorTitle.value = title;
    calculatorExpression.value = String(row[field] ?? '');
    calculatorError.value = '';
    calculatorOpen.value = true;
    nextTick(() => {
        const input = calculatorInput.value;

        if (input) {
            input.focus();
            input.setSelectionRange(input.value.length, input.value.length);
        }
    });
}

function closeCalculator() {
    calculatorOpen.value = false;
    calculatorTarget.value = null;
    calculatorError.value = '';

    const opener = calculatorOpener;
    calculatorOpener = null;
    nextTick(() => opener?.focus?.());
}

function trapCalculatorFocus(event) {
    const focusable = [...event.currentTarget.querySelectorAll('button:not([disabled]), input:not([disabled])')];

    if (!focusable.length) {
        return;
    }

    const first = focusable[0];
    const last = focusable[focusable.length - 1];

    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
}

function appendCalculatorValue(value) {
    const operators = { '×': '*', '÷': '/', '−': '-' };

    calculatorExpression.value += operators[value] ?? value;
    calculatorError.value = '';
}

function clearCalculator() {
    calculatorExpression.value = '';
    calculatorError.value = '';
}

function backspaceCalculator() {
    calculatorExpression.value = calculatorExpression.value.slice(0, -1);
    calculatorError.value = '';
}

function handleCalculatorKey(key) {
    if (key === 'Clear') {
        clearCalculator();

        return;
    }

    if (key === 'Backspace') {
        backspaceCalculator();

        return;
    }

    if (key === '=') {
        evaluateCalculator();

        return;
    }

    appendCalculatorValue(key);
}

function evaluateCalculator() {
    try {
        const result = calculateExpression(calculatorExpression.value);

        if (result < 0) {
            calculatorError.value = 'Amounts cannot be negative.';

            return;
        }

        calculatorExpression.value = String(result);
        calculatorError.value = '';
    } catch (error) {
        if (!(error instanceof Error)) {
            throw error;
        }

        calculatorError.value = error.message;
    }
}

function useCalculatorResult() {
    try {
        const result = calculateExpression(calculatorExpression.value);

        if (result < 0) {
            calculatorError.value = 'Amounts cannot be negative.';

            return;
        }

        calculatorTarget.value.row[calculatorTarget.value.field] = String(result);
        closeCalculator();
    } catch (error) {
        if (!(error instanceof Error)) {
            throw error;
        }

        calculatorError.value = error.message;
    }
}

const plannedIncome = computed(() => total(form.income, 'budgeted_amount'));
const actualIncome = computed(() => total(form.income, 'actual_amount'));
const plannedExpenses = computed(() => total(form.expenses, 'budgeted_amount'));
const actualExpenses = computed(() => total(form.expenses, 'actual_amount'));
const hasActuals = computed(() => [...form.income, ...form.expenses].some((row) => (
    row.actual_amount !== '' && row.actual_amount !== null && row.actual_amount !== undefined
)));
const plannedBalance = computed(() => plannedIncome.value - plannedExpenses.value);
const actualBalance = computed(() => actualIncome.value - actualExpenses.value);
const displayedBalance = computed(() => hasActuals.value ? actualBalance.value : plannedBalance.value);
const savingsCategory = computed(() => props.categories.find((category) => category.name === 'Savings'));
const plannedSavings = computed(() => total(
    form.expenses.filter((row) => row.category_id === savingsCategory.value?.id),
    'budgeted_amount',
));
const savingsRate = computed(() => plannedIncome.value > 0
    ? Math.round((plannedSavings.value / plannedIncome.value) * 100)
    : null);
const categoryTotals = computed(() => props.categories.map((category) => {
    const rows = form.expenses.filter((row) => row.category_id === category.id);

    return {
        ...category,
        budgeted: total(rows, 'budgeted_amount'),
        actual: total(rows, 'actual_amount'),
    };
}).filter((category) => category.budgeted > 0 || category.actual > 0));
const chartScale = computed(() => Math.max(
    1,
    ...categoryTotals.value.flatMap((category) => [category.budgeted, category.actual]),
));
const allocationGroups = computed(() => [
    { name: 'Needs', group: 'need', target: 50, detail: 'Housing, transport, food, bills, health' },
    { name: 'Wants', group: 'want', target: 30, detail: 'Personal and other' },
    { name: 'Savings & debt', group: 'save', target: 20, detail: 'Savings plus debt repayments' },
].map((allocation) => {
    const categoryIds = props.categories
        .filter((category) => category.allocation_group === allocation.group)
        .map((category) => category.id);
    const amount = form.expenses
        .filter((row) => categoryIds.includes(row.category_id))
        .reduce((sum, row) => sum + numeric(row.budgeted_amount), 0);
    const percentage = plannedIncome.value > 0 ? (amount / plannedIncome.value) * 100 : 0;
    const outOfRange = allocation.group === 'save'
        ? percentage < allocation.target
        : percentage > allocation.target;

    return { ...allocation, amount, percentage, outOfRange };
}));
const allocationScale = computed(() => Math.max(plannedIncome.value, plannedExpenses.value, 1));
const budgetSegments = computed(() => categoryTotals.value
    .filter((category) => category.budgeted > 0)
    .map((category) => ({
        ...category,
        width: Math.min((category.budgeted / allocationScale.value) * 100, 100),
    })));
const unallocated = computed(() => Math.max(plannedIncome.value - plannedExpenses.value, 0));
const errors = computed(() => [...new Set(Object.values(form.errors))]);

function formatMoney(value) {
    return new Intl.NumberFormat('en-ZA', {
        style: 'currency',
        currency: form.currency,
        maximumFractionDigits: 2,
    }).format(value);
}

const groupOf = (row) => frozenGroups[row.key] ?? row.category_id;

function difference(row, type) {
    if (row.actual_amount === '' || row.actual_amount === null || row.actual_amount === undefined) {
        return null;
    }

    return type === 'income'
        ? numeric(row.actual_amount) - numeric(row.budgeted_amount)
        : numeric(row.budgeted_amount) - numeric(row.actual_amount);
}

function differenceClass(value) {
    if (value === null || value === 0) {
        return 'text-slate-300';
    }

    return value > 0 ? 'text-sky-300' : 'text-rose-300';
}

function scheduleSave() {
    saveStatus.value = 'unsaved';
    clearTimeout(saveTimer);
    saveTimer = setTimeout(() => persistBudget(), 700);
}

function persistBudget(afterSuccess) {
    clearTimeout(saveTimer);

    if (form.processing) {
        savePending = true;

        return;
    }

    if (!form.isDirty) {
        if (afterSuccess) {
            afterSuccess();
        }

        return;
    }

    const submittedData = JSON.parse(JSON.stringify(form.data()));

    form.transform((data) => ({
        currency: data.currency,
        revision: props.budget.revision,
        income: data.income.map(({ name, budgeted_amount, actual_amount }) => ({
            name,
            budgeted_amount,
            actual_amount,
        })),
        expenses: data.expenses.map(({ name, category_id, budgeted_amount, actual_amount }) => ({
            name,
            category_id,
            budgeted_amount,
            actual_amount,
        })),
    })).put(`/dashboard/${props.budget.month}/entries`, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            saveStatus.value = 'saving';
        },
        onSuccess: () => {
            form.defaults(submittedData);
            const hasUnsavedChanges = JSON.stringify(form.data()) !== JSON.stringify(submittedData);
            form.isDirty = hasUnsavedChanges;
            saveStatus.value = hasUnsavedChanges ? 'unsaved' : 'saved';

            if (afterSuccess) {
                afterSuccess();
            }
        },
        onError: () => {
            saveStatus.value = 'error';
        },
        onFinish: () => {
            if (savePending) {
                savePending = false;
                clearTimeout(saveTimer);
                saveTimer = setTimeout(() => persistBudget(), 0);
            }
        },
    });
}

function shiftMonth(offset) {
    const match = /^(\d{4})-(\d{2})$/.exec(selectedMonth.value);

    if (!match) {
        return;
    }

    const shifted = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1 + offset, 1));
    selectedMonth.value = `${shifted.getUTCFullYear()}-${String(shifted.getUTCMonth() + 1).padStart(2, '0')}`;
    changeMonth();
}

function changeMonth() {
    const monthToOpen = selectedMonth.value;
    const navigate = () => router.get('/dashboard', {
        month: monthToOpen,
        from: props.budget.month,
    }, {
        preserveScroll: true,
        preserveState: false,
    });

    if (form.isDirty) {
        persistBudget(navigate);

        return;
    }

    navigate();
}

function showUndo(message, snapshot) {
    clearTimeout(undoTimer);
    undoNotice.value = message;
    undoTimer = setTimeout(() => {
        undoNotice.value = '';
    }, 6000);
    undoSnapshot.value = snapshot;
}

const undoSnapshot = ref(null);

function snapshotForm() {
    return {
        currency: form.currency,
        income: JSON.parse(JSON.stringify(form.income)),
        expenses: JSON.parse(JSON.stringify(form.expenses)),
    };
}

function addIncome() {
    form.income.push({
        key: createRowKey(),
        name: '',
        category_id: null,
        budgeted_amount: '',
        actual_amount: '',
    });
}

function addExpense(categoryId) {
    const key = createRowKey();

    form.expenses.push({
        key,
        name: '',
        category_id: categoryId,
        budgeted_amount: '',
        actual_amount: '',
    });

    nextTick(() => document.getElementById(`${key}-name`)?.focus());
}

function removeRow(type, index) {
    const snapshot = snapshotForm();
    const row = form[type][index];
    form[type].splice(index, 1);
    showUndo(`Removed ${row.name || (type === 'income' ? 'income row' : 'expense row')}.`, snapshot);
}

function clearActuals() {
    showUndo('Actual amounts cleared.', snapshotForm());
    [...form.income, ...form.expenses].forEach((row) => {
        row.actual_amount = '';
    });
}

function clearAmounts() {
    showUndo('All amounts cleared.', snapshotForm());
    [...form.income, ...form.expenses].forEach((row) => {
        row.budgeted_amount = '';
        row.actual_amount = '';
    });
}

function undoLastChange() {
    if (!undoSnapshot.value) {
        return;
    }

    form.currency = undoSnapshot.value.currency;
    form.income = undoSnapshot.value.income;
    form.expenses = undoSnapshot.value.expenses;
    undoSnapshot.value = null;
    undoNotice.value = '';
    clearTimeout(undoTimer);
}

async function copyCsv() {
    const neutralizeFormula = (value) => (/^[=+\-@\t\r]/.test(value) ? `'${value}` : value);
    const quote = (value) => `"${neutralizeFormula(String(value ?? '')).replace(/"/g, '""')}"`;
    const lines = [
        ['Type', 'Category', 'Item', 'Budgeted', 'Actual'].map(quote).join(','),
        ...form.income.map((row) => [
            'Income',
            '',
            row.name,
            row.budgeted_amount,
            row.actual_amount,
        ].map(quote).join(',')),
        ...form.expenses.map((row) => [
            'Expense',
            props.categories.find((category) => category.id === row.category_id)?.name ?? '',
            row.name,
            row.budgeted_amount,
            row.actual_amount,
        ].map(quote).join(',')),
    ];

    csvText.value = lines.join('\n');

    try {
        await navigator.clipboard.writeText(csvText.value);
        showUndo('CSV copied to clipboard.', null);
    } catch {
        showCsv.value = true;
        undoNotice.value = 'Clipboard access is unavailable. Copy the CSV text below.';
    }
}

watch(
    () => [form.currency, form.income, form.expenses],
    scheduleSave,
    { deep: true },
);

onMounted(() => {
    if (!props.budget.persisted && (form.income.length || form.expenses.length)) {
        form.defaults({ ...form.data(), income: [], expenses: [] });
        scheduleSave();
    }

    if (!summarySentinel.value || typeof IntersectionObserver === 'undefined') {
        return;
    }

    summaryObserver = new IntersectionObserver(([entry]) => {
        showStickySummary.value = !entry.isIntersecting && entry.boundingClientRect.top < 0;
    });
    summaryObserver.observe(summarySentinel.value);
});

onBeforeUnmount(() => {
    clearTimeout(saveTimer);
    clearTimeout(undoTimer);
    summaryObserver?.disconnect();
});
</script>

<template>
    <Head title="Budget planner" />

    <main class="min-h-screen bg-[#0a2540] text-white">
        <header class="border-b border-[#24497a]" :inert="calculatorOpen || undefined">
            <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-4 py-5 sm:px-6 lg:px-8">
                <Link href="/dashboard" class="flex items-center gap-3 text-lg font-semibold tracking-tight">
                    <span class="grid h-10 w-10 place-items-center rounded-xl bg-[#8fd3ff] text-[#0a2540]">
                        <svg viewBox="0 0 24 24" fill="none" class="h-6 w-6" aria-hidden="true">
                            <path d="M4 17.5 9.2 12l3.4 3.2L20 7.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                            <path d="M15.5 7.5H20V12" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </span>
                    {{ appName }}
                </Link>

                <div class="flex flex-wrap items-center gap-3">
                    <div class="flex items-center gap-2 text-sm text-[#a9c1dc]">
                        <button
                            type="button"
                            :disabled="form.processing"
                        class="grid h-11 w-11 place-items-center rounded-lg border border-[#24497a] bg-[#10305a] text-white hover:border-[#8fd3ff] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8fd3ff] disabled:opacity-60"
                            aria-label="Previous month"
                            @click="shiftMonth(-1)"
                        >
                            &lsaquo;
                        </button>
                        <label class="flex items-center gap-2">
                            Month
                            <input
                                v-model="selectedMonth"
                                type="month"
                                :disabled="form.processing"
                                class="h-11 rounded-lg border border-[#24497a] bg-[#10305a] px-3 text-white focus:border-[#8fd3ff] focus:outline-none disabled:opacity-60"
                                aria-label="Budget month"
                                @change="changeMonth"
                            >
                        </label>
                        <button
                            type="button"
                            :disabled="form.processing"
                        class="grid h-11 w-11 place-items-center rounded-lg border border-[#24497a] bg-[#10305a] text-white hover:border-[#8fd3ff] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8fd3ff] disabled:opacity-60"
                            aria-label="Next month"
                            @click="shiftMonth(1)"
                        >
                            &rsaquo;
                        </button>
                    </div>
                    <label class="flex items-center gap-2 text-sm text-[#a9c1dc]">
                        Currency
                        <select
                            v-model="form.currency"
                            class="h-11 rounded-lg border border-[#24497a] bg-[#10305a] px-3 text-white focus:border-[#8fd3ff] focus:outline-none disabled:opacity-60"
                            aria-label="Currency"
                        >
                            <option v-for="currency in currencies" :key="currency.code" :value="currency.code">
                                {{ currency.label }}
                            </option>
                        </select>
                    </label>
                    <span class="hidden text-sm text-[#a9c1dc] sm:inline">{{ user.name }}</span>
                    <Link
                        href="/account/password"
                        class="grid h-11 place-items-center rounded-lg border border-[#24497a] px-3 text-sm font-medium hover:border-[#8fd3ff] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8fd3ff]"
                    >
                        Account
                    </Link>
                    <button
                        type="button"
                        class="h-11 rounded-lg border border-[#24497a] px-3 text-sm font-medium hover:border-[#8fd3ff] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8fd3ff]"
                        @click="router.post('/logout')"
                    >
                        Sign out
                    </button>
                </div>
            </div>
        </header>

        <div
            v-if="showStickySummary"
            :inert="calculatorOpen || undefined"
            class="fixed inset-x-0 top-0 z-40 border-b border-[#24497a] bg-[#0a2540]/95 shadow-lg backdrop-blur"
            role="region"
            aria-label="Monthly budget summary"
        >
            <div class="mx-auto flex max-w-7xl items-center gap-6 overflow-x-auto px-4 py-3 sm:px-6 lg:px-8">
                <div class="shrink-0">
                    <p class="text-xs font-semibold uppercase tracking-[0.14em] text-[#8fd3ff]">Left over</p>
                    <p class="text-xl font-semibold leading-tight">{{ formatMoney(displayedBalance) }}</p>
                </div>
                <div class="grid min-w-[520px] flex-1 grid-cols-4 gap-4">
                    <div>
                        <p class="text-base font-semibold leading-tight">{{ formatMoney(plannedIncome) }}</p>
                        <p class="text-xs text-[#a9c1dc]">Income</p>
                    </div>
                    <div>
                        <p class="text-base font-semibold leading-tight">{{ formatMoney(plannedExpenses) }}</p>
                        <p class="text-xs text-[#a9c1dc]">Budgeted spending</p>
                    </div>
                    <div>
                        <p class="text-base font-semibold leading-tight">{{ formatMoney(actualExpenses) }}</p>
                        <p class="text-xs text-[#a9c1dc]">Spent so far</p>
                    </div>
                    <div>
                        <p class="text-base font-semibold leading-tight">{{ savingsRate === null ? '—' : `${savingsRate}%` }}</p>
                        <p class="text-xs text-[#a9c1dc]">Savings rate</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8" :inert="calculatorOpen || undefined">
            <section class="py-10 sm:py-14">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <p class="text-sm font-semibold uppercase tracking-[0.18em] text-[#8fd3ff]">
                            Monthly overview
                        </p>
                        <h1 class="mt-3 text-3xl font-light tracking-tight sm:text-5xl">
                            Left over this month
                        </h1>
                    </div>
                    <p class="text-sm text-[#a9c1dc]" aria-live="polite">
                        <span v-if="saveStatus === 'saving'">Saving…</span>
                        <span v-else-if="saveStatus === 'unsaved'">Unsaved changes</span>
                        <span v-else-if="saveStatus === 'error'" class="text-rose-300">Could not save. Check the errors below.</span>
                        <span v-else>All changes saved</span>
                    </p>
                </div>

                <p v-if="errors.length" class="mt-4 rounded-xl border border-rose-400/40 bg-rose-950/40 p-4 text-sm text-rose-200" role="alert">
                    <span v-for="(error, index) in errors" :key="index" class="block">{{ error }}</span>
                </p>
                <p v-if="!categories.length" class="mt-4 rounded-xl border border-amber-300/40 bg-amber-950/30 p-4 text-sm text-amber-100" role="status">
                    No budget categories are available yet. Run <code>php artisan db:seed</code> to load the planner categories.
                </p>

                <p class="mt-8 break-all text-5xl font-light leading-none tracking-tight sm:text-7xl lg:text-8xl">
                    {{ formatMoney(displayedBalance) }}
                </p>
                <p class="mt-4 max-w-3xl text-sm leading-6 text-[#a9c1dc] sm:text-base">
                    <template v-if="hasActuals">
                        Based on actual amounts. Your plan left {{ formatMoney(plannedBalance) }}.
                        <span v-if="actualBalance >= plannedBalance">
                            You are ahead by {{ formatMoney(actualBalance - plannedBalance) }}.
                        </span>
                        <span v-else>
                            You are behind by {{ formatMoney(plannedBalance - actualBalance) }}.
                        </span>
                    </template>
                    <template v-else>
                        Planned: income {{ formatMoney(plannedIncome) }} minus budgeted spending {{ formatMoney(plannedExpenses) }}.
                    </template>
                </p>

                <div class="mt-8 grid gap-5 border-t border-[#24497a] pt-5 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <p class="text-2xl font-semibold sm:text-3xl">{{ formatMoney(plannedIncome) }}</p>
                        <p class="mt-1 text-sm text-[#a9c1dc]">Budgeted income</p>
                    </div>
                    <div>
                        <p class="text-2xl font-semibold sm:text-3xl">{{ formatMoney(plannedExpenses) }}</p>
                        <p class="mt-1 text-sm text-[#a9c1dc]">Budgeted spending</p>
                    </div>
                    <div>
                        <p class="text-2xl font-semibold sm:text-3xl">{{ formatMoney(actualExpenses) }}</p>
                        <p class="mt-1 text-sm text-[#a9c1dc]">Spent so far</p>
                    </div>
                    <div>
                        <p class="text-2xl font-semibold sm:text-3xl">{{ savingsRate === null ? '—' : `${savingsRate}%` }}</p>
                        <p class="mt-1 text-sm text-[#a9c1dc]">Savings rate (planned)</p>
                    </div>
                </div>

                <div class="mt-8">
                    <div
                        class="flex h-14 overflow-hidden rounded-xl bg-[#173a66]"
                        role="img"
                        aria-label="Breakdown of budgeted income"
                    >
                        <div
                            v-for="segment in budgetSegments"
                            :key="segment.id"
                            class="flex shrink-0 items-center justify-center overflow-hidden px-1 text-xs font-semibold text-[#0a2540]"
                            :style="{ width: `${segment.width}%`, backgroundColor: segment.color }"
                            :title="`${segment.name}: ${formatMoney(segment.budgeted)}`"
                        >
                            <span v-if="segment.width > 8">{{ segment.name }}</span>
                        </div>
                        <div
                            v-if="unallocated > 0"
                            class="flex min-w-0 flex-1 items-center justify-center bg-[repeating-linear-gradient(135deg,#173a66_0_8px,#1d4577_8px_16px)] px-2 text-xs font-semibold"
                        >
                            <span v-if="unallocated / allocationScale > 0.07">Unallocated</span>
                        </div>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-sm text-[#a9c1dc]">
                        <span v-for="segment in budgetSegments" :key="`key-${segment.id}`" class="inline-flex items-center gap-2">
                            <span class="h-2.5 w-2.5 rounded-sm" :style="{ backgroundColor: segment.color }"></span>
                            {{ segment.name }} {{ plannedIncome ? Math.round((segment.budgeted / plannedIncome) * 100) : 0 }}%
                        </span>
                        <span v-if="unallocated > 0" class="inline-flex items-center gap-2">
                            <span class="h-2.5 w-2.5 rounded-sm bg-[#1d4577] ring-1 ring-[#8fd3ff]/40"></span>
                            Unallocated {{ formatMoney(unallocated) }}
                        </span>
                        <span v-if="plannedExpenses > plannedIncome" class="text-rose-300">
                            Budget exceeds income by {{ formatMoney(plannedExpenses - plannedIncome) }}
                        </span>
                    </div>
                </div>
                <div ref="summarySentinel" aria-hidden="true" class="h-px"></div>
            </section>

            <section class="border-t border-[#24497a] py-10 sm:py-12">
                <div class="mb-5">
                    <h2 class="text-3xl font-light sm:text-4xl">Income</h2>
                    <p class="mt-2 text-sm text-[#a9c1dc]">
                        What comes in after tax. Difference is positive when you earned more than planned.
                    </p>
                </div>

                <div v-if="!form.income.length" class="rounded-xl border border-dashed border-[#376092] p-5 text-sm text-[#a9c1dc]">
                    Add income sources to start your plan.
                </div>
                <div class="space-y-3">
                    <div
                        v-for="(row, index) in form.income"
                        :key="row.key"
                        class="grid grid-cols-2 gap-3 rounded-xl border border-[#24497a] bg-[#10305a]/70 p-3 sm:grid-cols-[minmax(160px,1.5fr)_repeat(3,minmax(110px,1fr))_auto] sm:items-end"
                    >
                        <label class="col-span-2 text-xs font-medium text-[#a9c1dc] sm:col-span-1">
                            Source
                            <input
                                v-model="row.name"
                                type="text"
                                maxlength="120"
                                placeholder="Income source"
                                class="mt-1 h-11 w-full rounded-lg border border-transparent bg-transparent px-2 text-base text-white placeholder:text-[#7190b1] hover:border-[#24497a] focus:border-[#8fd3ff] focus:bg-[#0a2540] focus:outline-none"
                                aria-label="Income source"
                            >
                        </label>
                        <div class="min-w-0 text-xs font-medium text-[#a9c1dc]">
                            <label :for="`${row.key}-budgeted`">Budgeted</label>
                            <div class="mt-1 flex min-w-0 items-center gap-1">
                                <input
                                    :id="`${row.key}-budgeted`"
                                    v-model="row.budgeted_amount"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    inputmode="decimal"
                                    placeholder="0.00"
                                    class="h-11 min-w-0 flex-1 rounded-lg border border-transparent bg-transparent px-2 text-right text-base text-white placeholder:text-[#7190b1] hover:border-[#24497a] focus:border-[#8fd3ff] focus:bg-[#0a2540] focus:outline-none"
                                    aria-label="Budgeted income"
                                >
                                <button
                                    type="button"
                                    class="grid h-11 w-10 shrink-0 place-items-center rounded-lg border border-[#24497a] text-[#a9c1dc] hover:border-[#8fd3ff] hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8fd3ff]"
                                    aria-label="Open calculator for budgeted income"
                                    title="Open calculator"
                                    @click="openCalculator(row, 'budgeted_amount', 'Budgeted income')"
                                >
                                    <svg viewBox="0 0 24 24" fill="none" class="h-5 w-5" aria-hidden="true">
                                        <rect x="5" y="3" width="14" height="18" rx="2" stroke="currentColor" stroke-width="1.7" />
                                        <path d="M8 7h8v3H8zM8 14h.01M12 14h.01M16 14h.01M8 17h.01M12 17h.01M16 17h.01" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                        <div class="min-w-0 text-xs font-medium text-[#a9c1dc]">
                            <label :for="`${row.key}-actual`">Actual</label>
                            <div class="mt-1 flex min-w-0 items-center gap-1">
                                <input
                                    :id="`${row.key}-actual`"
                                    v-model="row.actual_amount"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    inputmode="decimal"
                                    placeholder="—"
                                    class="h-11 min-w-0 flex-1 rounded-lg border border-transparent bg-transparent px-2 text-right text-base text-white placeholder:text-[#7190b1] hover:border-[#24497a] focus:border-[#8fd3ff] focus:bg-[#0a2540] focus:outline-none"
                                    aria-label="Actual income"
                                >
                                <button
                                    type="button"
                                    class="grid h-11 w-10 shrink-0 place-items-center rounded-lg border border-[#24497a] text-[#a9c1dc] hover:border-[#8fd3ff] hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8fd3ff]"
                                    aria-label="Open calculator for actual income"
                                    title="Open calculator"
                                    @click="openCalculator(row, 'actual_amount', 'Actual income')"
                                >
                                    <svg viewBox="0 0 24 24" fill="none" class="h-5 w-5" aria-hidden="true">
                                        <rect x="5" y="3" width="14" height="18" rx="2" stroke="currentColor" stroke-width="1.7" />
                                        <path d="M8 7h8v3H8zM8 14h.01M12 14h.01M16 14h.01M8 17h.01M12 17h.01M16 17h.01" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                        <div class="self-center px-2 text-right text-sm font-semibold sm:text-left">
                            <span class="text-xs font-medium text-[#a9c1dc] sm:hidden">Difference · </span>
                            <span :class="differenceClass(difference(row, 'income'))">
                                {{ difference(row, 'income') === null ? '—' : `${difference(row, 'income') > 0 ? '+' : ''}${formatMoney(difference(row, 'income'))}` }}
                            </span>
                        </div>
                        <button
                            type="button"
                            :disabled="form.processing"
                            class="col-span-2 h-10 rounded-lg px-3 text-sm text-[#a9c1dc] hover:bg-rose-400/10 hover:text-rose-300 disabled:opacity-50 sm:col-span-1"
                            :aria-label="`Remove ${row.name || 'income row'}`"
                            @click="removeRow('income', index)"
                        >
                            Remove
                        </button>
                    </div>
                </div>

                <div class="mt-5 grid grid-cols-2 gap-3 rounded-xl bg-[#10305a] p-4 text-sm sm:grid-cols-4">
                    <strong>Total income</strong>
                    <span class="text-right font-semibold">{{ formatMoney(plannedIncome) }}</span>
                    <span class="text-right font-semibold">{{ formatMoney(actualIncome) }}</span>
                    <span class="text-right font-semibold" :class="differenceClass(actualIncome - plannedIncome)">
                        {{ actualIncome - plannedIncome > 0 ? '+' : '' }}{{ formatMoney(actualIncome - plannedIncome) }}
                    </span>
                </div>
                <button
                    type="button"
                    :disabled="form.processing"
                    class="mt-4 h-11 rounded-lg border border-[#376092] px-4 text-sm font-semibold hover:border-[#8fd3ff] disabled:opacity-50"
                    @click="addIncome"
                >
                    + Add income
                </button>
            </section>

            <section class="border-t border-[#24497a] py-10 sm:py-12">
                <div class="mb-5">
                    <h2 class="text-3xl font-light sm:text-4xl">Expenses</h2>
                    <p class="mt-2 text-sm text-[#a9c1dc]">
                        Grouped by category. Difference is positive when you spent less than planned.
                    </p>
                </div>

                <div v-if="!form.expenses.length" class="rounded-xl border border-dashed border-[#376092] p-5 text-sm text-[#a9c1dc]">
                    Add expense rows to see a category breakdown.
                </div>
                <div v-for="category in categories" :key="category.id" class="mb-7">
                    <template v-if="form.expenses.some((row) => groupOf(row) === category.id)">
                        <div class="mb-3 flex items-center justify-between gap-3">
                            <h3 class="flex items-center gap-2 text-lg font-semibold text-[#8fd3ff]">
                                <span class="h-2.5 w-2.5 rounded-sm" :style="{ backgroundColor: category.color }"></span>
                                {{ category.name }}
                            </h3>
                            <button
                                type="button"
                                :disabled="form.processing"
                                class="h-9 rounded-lg border border-[#376092] px-3 text-sm font-semibold hover:border-[#8fd3ff] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8fd3ff] disabled:opacity-50"
                                :aria-label="`Add expense to ${category.name}`"
                                @click="addExpense(category.id)"
                            >
                                + Add
                            </button>
                        </div>
                        <div class="space-y-3">
                            <div
                                v-for="(row, index) in form.expenses.filter((expense) => groupOf(expense) === category.id)"
                                :key="row.key"
                                class="grid grid-cols-2 gap-3 rounded-xl border border-[#24497a] bg-[#10305a]/70 p-3 sm:grid-cols-[minmax(150px,1.2fr)_minmax(140px,1fr)_repeat(3,minmax(100px,.8fr))_auto] sm:items-end"
                            >
                                <label class="col-span-2 text-xs font-medium text-[#a9c1dc] sm:col-span-1">
                                    Item
                                    <input
                                        :id="`${row.key}-name`"
                                        v-model="row.name"
                                        type="text"
                                        maxlength="120"
                                        placeholder="Expense"
                                        class="mt-1 h-11 w-full rounded-lg border border-transparent bg-transparent px-2 text-base text-white placeholder:text-[#7190b1] hover:border-[#24497a] focus:border-[#8fd3ff] focus:bg-[#0a2540] focus:outline-none"
                                        aria-label="Expense name"
                                    >
                                </label>
                                <label class="col-span-2 text-xs font-medium text-[#a9c1dc] sm:col-span-1">
                                    Category
                                    <select
                                        v-model.number="row.category_id"
                                        @focus="frozenGroups[row.key] = row.category_id"
                                        @blur="delete frozenGroups[row.key]"
                                        class="mt-1 h-11 w-full rounded-lg border border-[#24497a] bg-[#10305a] px-2 text-base text-white focus:border-[#8fd3ff] focus:outline-none"
                                        aria-label="Expense category"
                                    >
                                        <option v-for="option in categories" :key="option.id" :value="option.id">
                                            {{ option.name }}
                                        </option>
                                    </select>
                                </label>
                                <div class="min-w-0 text-xs font-medium text-[#a9c1dc]">
                                    <label :for="`${row.key}-budgeted`">Budgeted</label>
                                    <div class="mt-1 flex min-w-0 items-center gap-1">
                                        <input
                                            :id="`${row.key}-budgeted`"
                                            v-model="row.budgeted_amount"
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            inputmode="decimal"
                                            placeholder="0.00"
                                            class="h-11 min-w-0 flex-1 rounded-lg border border-transparent bg-transparent px-2 text-right text-base text-white placeholder:text-[#7190b1] hover:border-[#24497a] focus:border-[#8fd3ff] focus:bg-[#0a2540] focus:outline-none"
                                            aria-label="Budgeted expense"
                                        >
                                        <button
                                            type="button"
                                            class="grid h-11 w-10 shrink-0 place-items-center rounded-lg border border-[#24497a] text-[#a9c1dc] hover:border-[#8fd3ff] hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8fd3ff]"
                                            aria-label="Open calculator for budgeted expense"
                                            title="Open calculator"
                                            @click="openCalculator(row, 'budgeted_amount', 'Budgeted expense')"
                                        >
                                            <svg viewBox="0 0 24 24" fill="none" class="h-5 w-5" aria-hidden="true">
                                                <rect x="5" y="3" width="14" height="18" rx="2" stroke="currentColor" stroke-width="1.7" />
                                                <path d="M8 7h8v3H8zM8 14h.01M12 14h.01M16 14h.01M8 17h.01M12 17h.01M16 17h.01" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
                                            </svg>
                                        </button>
                                    </div>
                                </div>
                                <div class="min-w-0 text-xs font-medium text-[#a9c1dc]">
                                    <label :for="`${row.key}-actual`">Actual</label>
                                    <div class="mt-1 flex min-w-0 items-center gap-1">
                                        <input
                                            :id="`${row.key}-actual`"
                                            v-model="row.actual_amount"
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            inputmode="decimal"
                                            placeholder="—"
                                            class="h-11 min-w-0 flex-1 rounded-lg border border-transparent bg-transparent px-2 text-right text-base text-white placeholder:text-[#7190b1] hover:border-[#24497a] focus:border-[#8fd3ff] focus:bg-[#0a2540] focus:outline-none"
                                            aria-label="Actual expense"
                                        >
                                        <button
                                            type="button"
                                            class="grid h-11 w-10 shrink-0 place-items-center rounded-lg border border-[#24497a] text-[#a9c1dc] hover:border-[#8fd3ff] hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8fd3ff]"
                                            aria-label="Open calculator for actual expense"
                                            title="Open calculator"
                                            @click="openCalculator(row, 'actual_amount', 'Actual expense')"
                                        >
                                            <svg viewBox="0 0 24 24" fill="none" class="h-5 w-5" aria-hidden="true">
                                                <rect x="5" y="3" width="14" height="18" rx="2" stroke="currentColor" stroke-width="1.7" />
                                                <path d="M8 7h8v3H8zM8 14h.01M12 14h.01M16 14h.01M8 17h.01M12 17h.01M16 17h.01" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
                                            </svg>
                                        </button>
                                    </div>
                                </div>
                                <div class="self-center px-2 text-right text-sm font-semibold sm:text-left">
                                    <span class="text-xs font-medium text-[#a9c1dc] sm:hidden">Difference · </span>
                                    <span :class="differenceClass(difference(row, 'expense'))">
                                        {{ difference(row, 'expense') === null ? '—' : `${difference(row, 'expense') > 0 ? '+' : ''}${formatMoney(difference(row, 'expense'))}` }}
                                    </span>
                                </div>
                                <button
                                    type="button"
                                    :disabled="form.processing"
                                    class="col-span-2 h-10 rounded-lg px-3 text-sm text-[#a9c1dc] hover:bg-rose-400/10 hover:text-rose-300 disabled:opacity-50 sm:col-span-1"
                                    :aria-label="`Remove ${row.name || 'expense row'}`"
                                    @click="removeRow('expenses', form.expenses.indexOf(row))"
                                >
                                    Remove
                                </button>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="mt-5 grid grid-cols-2 gap-3 rounded-xl bg-[#10305a] p-4 text-sm sm:grid-cols-5">
                    <strong class="col-span-2 sm:col-span-1">Total expenses</strong>
                    <span class="text-right font-semibold">{{ formatMoney(plannedExpenses) }}</span>
                    <span class="text-right font-semibold">{{ formatMoney(actualExpenses) }}</span>
                    <span class="text-right font-semibold" :class="differenceClass(plannedExpenses - actualExpenses)">
                        {{ plannedExpenses - actualExpenses > 0 ? '+' : '' }}{{ formatMoney(plannedExpenses - actualExpenses) }}
                    </span>
                </div>
                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <select
                        v-model.number="selectedCategory"
                        :disabled="!categories.length"
                        class="h-11 rounded-lg border border-[#24497a] bg-[#10305a] px-3 text-white focus:border-[#8fd3ff] focus:outline-none disabled:opacity-50"
                        aria-label="Category for new expense"
                    >
                        <option v-for="category in categories" :key="category.id" :value="category.id">
                            {{ category.name }}
                        </option>
                    </select>
                    <button
                        type="button"
                        :disabled="form.processing || !categories.length"
                        class="h-11 rounded-lg border border-[#376092] px-4 text-sm font-semibold hover:border-[#8fd3ff] disabled:opacity-50"
                        @click="addExpense(selectedCategory)"
                    >
                        + Add expense
                    </button>
                </div>
            </section>

            <section class="border-t border-[#24497a] py-10 sm:py-12">
                <h2 class="text-3xl font-light sm:text-4xl">By category</h2>
                <p class="mt-2 text-sm text-[#a9c1dc]">
                    Pale bar is the budget; solid bar is what you have actually spent. Pink means over budget.
                </p>
                <div v-if="!categoryTotals.length" class="mt-5 text-sm text-[#a9c1dc]">
                    Add some expenses to see the breakdown.
                </div>
                <div v-else class="mt-6 space-y-5">
                    <div v-for="category in categoryTotals" :key="category.id" class="grid gap-3 sm:grid-cols-[140px_minmax(0,1fr)_190px] sm:items-center">
                        <span class="font-semibold">{{ category.name }}</span>
                        <div class="relative h-7 overflow-hidden rounded-md bg-[#173a66]">
                            <div
                                class="absolute inset-y-0 left-0 rounded-md opacity-35"
                                :style="{ width: `${(category.budgeted / chartScale) * 100}%`, backgroundColor: category.color }"
                            ></div>
                            <div
                                class="absolute left-0 top-1/2 h-3 -translate-y-1/2 rounded-sm"
                                :style="{
                                    width: `${(category.actual / chartScale) * 100}%`,
                                    backgroundColor: category.actual > category.budgeted ? '#ff5c8a' : category.color,
                                }"
                            ></div>
                        </div>
                        <p class="text-right text-sm text-[#a9c1dc]">
                            <strong :class="category.actual > category.budgeted ? 'text-rose-300' : 'text-white'">
                                {{ formatMoney(category.actual) }}
                            </strong>
                            of {{ formatMoney(category.budgeted) }}
                        </p>
                    </div>
                </div>
            </section>

            <section class="border-t border-[#24497a] py-10 sm:py-12">
                <h2 class="text-3xl font-light sm:text-4xl">The 50/30/20 check</h2>
                <p class="mt-2 max-w-4xl text-sm leading-6 text-[#a9c1dc]">
                    A common rule of thumb: about 50% of take-home pay on needs, 30% on wants and 20% on savings and extra debt payments. Based on your budgeted figures.
                </p>
                <div class="mt-7 grid gap-7 md:grid-cols-3">
                    <div v-for="allocation in allocationGroups" :key="allocation.group">
                        <div class="text-sm text-[#a9c1dc]">{{ allocation.name }} · target {{ allocation.target }}%</div>
                        <p class="mt-2 text-5xl font-light" :class="allocation.outOfRange ? 'text-rose-300' : 'text-sky-300'">
                            {{ Math.round(allocation.percentage) }}%
                        </p>
                        <div class="relative my-3 h-2 rounded-full bg-[#173a66]">
                            <div
                                class="absolute inset-y-0 left-0 rounded-full"
                                :class="allocation.outOfRange ? 'bg-rose-400' : 'bg-sky-300'"
                                :style="{ width: `${Math.min(allocation.percentage, 100)}%` }"
                            ></div>
                            <span
                                class="absolute -top-1 -bottom-1 w-0.5 bg-white"
                                :style="{ left: `${allocation.target}%` }"
                            ></span>
                        </div>
                        <p class="text-sm text-[#a9c1dc]">{{ allocation.detail }} · {{ formatMoney(allocation.amount) }}</p>
                    </div>
                </div>
            </section>

            <footer class="border-t border-[#24497a] py-9 pb-14">
                <h2 class="text-2xl font-light">Tools</h2>
                <p class="mt-2 text-sm text-[#a9c1dc]">
                    Your figures are saved to your account. A new month copies this plan and clears actual amounts.
                </p>
                <div class="mt-4 flex flex-wrap gap-3">
                    <button
                        type="button"
                        :disabled="form.processing"
                        class="h-11 rounded-lg border border-[#376092] px-4 text-sm font-semibold hover:border-[#8fd3ff] disabled:opacity-50"
                        @click="clearActuals"
                    >
                        Clear actuals
                    </button>
                    <button
                        type="button"
                        :disabled="form.processing"
                        class="h-11 rounded-lg border border-[#376092] px-4 text-sm font-semibold hover:border-[#8fd3ff] disabled:opacity-50"
                        @click="clearAmounts"
                    >
                        Clear all amounts
                    </button>
                    <button
                        type="button"
                        :disabled="form.processing"
                        class="h-11 rounded-lg border border-[#376092] px-4 text-sm font-semibold hover:border-[#8fd3ff] disabled:opacity-50"
                        @click="copyCsv"
                    >
                        Copy as CSV
                    </button>
                </div>
                <textarea
                    v-if="showCsv"
                    v-model="csvText"
                    readonly
                    aria-label="CSV export"
                    class="mt-4 h-40 w-full rounded-lg border border-[#24497a] bg-[#10305a] p-3 text-sm text-white"
                ></textarea>
            </footer>
        </div>

        <div
            v-if="undoNotice"
            class="fixed bottom-4 left-1/2 z-10 flex max-w-[calc(100%-2rem)] -translate-x-1/2 items-center gap-3 rounded-xl bg-white px-4 py-2 text-sm font-semibold text-[#0a2540] shadow-xl"
            role="status"
        >
            <span>{{ undoNotice }}</span>
            <button
                v-if="undoSnapshot"
                type="button"
                class="h-9 rounded-lg bg-[#0a2540] px-3 text-white hover:bg-[#10305a]"
                @click="undoLastChange"
            >
                Undo
            </button>
            <button
                v-else
                type="button"
                class="h-9 rounded-lg bg-[#0a2540] px-3 text-white hover:bg-[#10305a]"
                aria-label="Dismiss notification"
                @click="undoNotice = ''"
            >
                Close
            </button>
        </div>

        <div
            v-if="calculatorOpen"
            class="fixed inset-0 z-30 grid place-items-center bg-[#06182c]/80 p-4 backdrop-blur-sm"
            role="presentation"
            @click.self="closeCalculator"
            @keydown.esc.window="closeCalculator"
        >
            <section
                class="w-full max-w-sm rounded-2xl border border-[#376092] bg-[#10305a] p-5 shadow-2xl"
                role="dialog"
                aria-modal="true"
                aria-labelledby="calculator-title"
                @keydown.tab="trapCalculatorFocus"
            >
                <div class="flex items-center justify-between gap-4">
                    <h2 id="calculator-title" class="text-lg font-semibold">{{ calculatorTitle }}</h2>
                    <button
                        type="button"
                        class="rounded-lg px-3 py-2 text-sm text-[#a9c1dc] hover:bg-[#173a66] hover:text-white focus-visible:outline-2 focus-visible:outline-[#8fd3ff]"
                        aria-label="Close calculator"
                        @click="closeCalculator"
                    >
                        Close
                    </button>
                </div>
                <label for="calculator-expression" class="sr-only">Calculation</label>
                <input
                    id="calculator-expression"
                    ref="calculatorInput"
                    v-model="calculatorExpression"
                    type="text"
                    inputmode="decimal"
                    autocomplete="off"
                    autofocus
                    class="mt-4 h-14 w-full rounded-lg border border-[#376092] bg-[#0a2540] px-4 text-right text-2xl text-white focus:border-[#8fd3ff] focus:outline-none"
                    :aria-invalid="Boolean(calculatorError)"
                    :aria-describedby="calculatorError ? 'calculator-help calculator-error' : 'calculator-help'"
                    @input="calculatorError = ''"
                    @keydown.enter.prevent="evaluateCalculator"
                >
                <p id="calculator-help" class="mt-2 text-xs text-[#a9c1dc]">
                    Use +, −, ×, ÷, and parentheses.
                </p>
                <p
                    v-if="calculatorError"
                    id="calculator-error"
                    class="mt-2 text-sm text-rose-300"
                    role="alert"
                >
                    {{ calculatorError }}
                </p>
                <div class="mt-4 grid grid-cols-4 gap-2">
                    <button
                        v-for="key in calculatorKeys"
                        :key="key"
                        type="button"
                        class="h-12 rounded-lg border border-[#376092] bg-[#0a2540]/60 text-base font-semibold text-white hover:border-[#8fd3ff] hover:bg-[#173a66] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8fd3ff]"
                        :class="['Clear', 'Backspace', '='].includes(key) ? 'text-[#8fd3ff]' : ''"
                        @click="handleCalculatorKey(key)"
                    >
                        {{ key === 'Backspace' ? 'Back' : key }}
                    </button>
                </div>
                <div class="mt-4 flex justify-end gap-3">
                    <button
                        type="button"
                        class="h-11 rounded-lg border border-[#376092] px-4 text-sm font-semibold text-[#a9c1dc] hover:border-[#8fd3ff] hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8fd3ff]"
                        @click="closeCalculator"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="h-11 rounded-lg bg-[#8fd3ff] px-4 text-sm font-semibold text-[#0a2540] hover:bg-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                        @click="useCalculatorResult"
                    >
                        Use amount
                    </button>
                </div>
            </section>
        </div>
    </main>
</template>
