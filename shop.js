'use strict';

const menuCards = Array.from(document.querySelectorAll('[data-menu-card]'));
const searchInput = document.querySelector('#menu-search');
const filterButtons = Array.from(document.querySelectorAll('[data-menu-filter]'));
const resultCount = document.querySelector('#menu-result-count');
const emptyFilterMessage = document.querySelector('#menu-empty-filter');
const itemCount = document.querySelector('#cart-item-count');
const subtotalNote = document.querySelector('#cart-subtotal-note');
const cartTotal = document.querySelector('#cart-total');
const clearButton = document.querySelector('#clear-order');
const priceLimit = document.querySelector('#menu-price-limit');
const sortSelect = document.querySelector('#menu-sort');
const menuGrid = document.querySelector('.shop-menu-grid');
const orderForm = document.querySelector('form[action="actions/place-order.php"]');
const submitButton = orderForm?.querySelector('button[type="submit"]');
const paymentOptions = Array.from(orderForm?.querySelectorAll('input[name="payment_method"]') ?? []);
const paymentSummary = document.querySelector('#payment-selection-summary');
const paymentSummaryTitle = document.querySelector('#payment-selection-title');
const paymentSummaryDescription = document.querySelector('#payment-selection-description');
const paymentSubmitMessage = document.querySelector('#checkout-payment-message');

let activeCategory = 'all';
let activeSort = 'featured';
const featuredOrder = new Map(menuCards.map((card, index) => [card, index]));

function updateMenuVisibility() {
    const searchTerm = searchInput.value.trim().toLocaleLowerCase();
    const maximumPrice = Number.parseFloat(priceLimit.value) || 0;
    let visibleItems = 0;

    for (const card of menuCards) {
        const matchesCategory = activeCategory === 'all'
            || card.dataset.menuCategory.trim().toLocaleLowerCase() === activeCategory;
        const price = Number.parseFloat(card.querySelector('[data-unit-price]').dataset.unitPrice);
        const searchableText = `${card.dataset.menuName} ${card.dataset.menuCategory} ${price}`.toLocaleLowerCase();
        const matchesSearch = searchTerm === '' || searchableText.includes(searchTerm);
        const matchesPrice = maximumPrice === 0 || price <= maximumPrice;
        card.hidden = !matchesCategory || !matchesSearch || !matchesPrice;
        if (!card.hidden) visibleItems += 1;
    }

    const hasFilters = searchTerm !== '' || activeCategory !== 'all' || maximumPrice > 0;
    resultCount.textContent = !hasFilters
        ? `${visibleItems} available`
        : `${visibleItems} of ${menuCards.length} items`;
    emptyFilterMessage.hidden = visibleItems !== 0;

    const sortedCards = [...menuCards].sort((first, second) => {
        if (activeSort === 'name') {
            return first.dataset.menuName.localeCompare(second.dataset.menuName);
        }
        if (activeSort === 'price-low' || activeSort === 'price-high') {
            const firstPrice = Number.parseFloat(first.querySelector('[data-unit-price]').dataset.unitPrice);
            const secondPrice = Number.parseFloat(second.querySelector('[data-unit-price]').dataset.unitPrice);
            return activeSort === 'price-low' ? firstPrice - secondPrice : secondPrice - firstPrice;
        }
        return featuredOrder.get(first) - featuredOrder.get(second);
    });
    menuGrid.append(...sortedCards);
}

function updateOrderSummary() {
    let quantityTotal = 0;
    let subtotalCents = 0;

    for (const card of menuCards) {
        const quantityInput = card.querySelector('input[type="number"]');
        const quantity = Number.parseInt(quantityInput.value, 10);
        if (!Number.isInteger(quantity) || quantity <= 0) continue;

        const unitPrice = Number.parseFloat(card.querySelector('[data-unit-price]').dataset.unitPrice);
        quantityTotal += quantity;
        subtotalCents += Math.round(unitPrice * 100) * quantity;
    }

    const formattedTotal = new Intl.NumberFormat('en-BD', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(subtotalCents / 100);

    itemCount.textContent = `${quantityTotal} ${quantityTotal === 1 ? 'item' : 'items'} selected`;
    subtotalNote.textContent = quantityTotal === 0
        ? 'Choose items to start your order'
        : 'Ready when you are';
    cartTotal.textContent = `৳${formattedTotal}`;
    clearButton.disabled = quantityTotal === 0;
    submitButton.disabled = quantityTotal === 0;
}

function updatePaymentSummary() {
    const manualTransferSelected = paymentOptions.some(
        option => option.checked && option.value === 'manual_transfer',
    );

    if (paymentSummary) {
        paymentSummary.dataset.selectedMethod = manualTransferSelected
            ? 'manual_transfer'
            : 'cash_on_delivery';
    }

    if (paymentSummaryTitle) {
        paymentSummaryTitle.textContent = manualTransferSelected
            ? 'Manual wallet transfer selected'
            : 'Cash on delivery selected';
    }
    if (paymentSummaryDescription) {
        paymentSummaryDescription.textContent = manualTransferSelected
            ? 'Transfer the exact total after ordering and submit your reference. Staff verify payment before processing.'
            : 'Pay when your rider arrives. No advance payment is needed.';
    }
    if (paymentSubmitMessage) {
        paymentSubmitMessage.textContent = manualTransferSelected
            ? 'Your order stays unpaid until cafe staff verify the wallet transfer.'
            : 'Pay cash when your rider delivers your order.';
    }
}

for (const option of paymentOptions) {
    option.addEventListener('change', updatePaymentSummary);
}

for (const button of filterButtons) {
    button.addEventListener('click', () => {
        activeCategory = button.dataset.menuFilter.trim().toLocaleLowerCase();
        for (const filterButton of filterButtons) {
            const isActive = filterButton === button;
            filterButton.classList.toggle('is-active', isActive);
            filterButton.setAttribute('aria-pressed', String(isActive));
        }
        updateMenuVisibility();
    });
}

searchInput.addEventListener('input', updateMenuVisibility);
priceLimit.addEventListener('change', updateMenuVisibility);
sortSelect.addEventListener('change', () => {
    activeSort = sortSelect.value;
    updateMenuVisibility();
});

for (const quantityInput of document.querySelectorAll('.shop-item-order input[type="number"]')) {
    quantityInput.addEventListener('input', updateOrderSummary);
    quantityInput.addEventListener('change', updateOrderSummary);
}

clearButton.addEventListener('click', () => {
    for (const quantityInput of document.querySelectorAll('.shop-item-order input[type="number"]')) {
        quantityInput.value = '0';
    }
    updateOrderSummary();
});

updateMenuVisibility();
updateOrderSummary();
updatePaymentSummary();
