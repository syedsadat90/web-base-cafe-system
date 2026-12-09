'use strict';

const reservationDate = document.querySelector('#reservation-date');
const reservationTime = document.querySelector('#reservation-time');
const guestCount = document.querySelector('#reservation-guests');
const availabilityNote = document.querySelector('#reservation-availability');
let availabilityRequest;
let currentSlots = {};

function updateReservationOptions() {
    const guests = Number(guestCount.value);
    for (const option of reservationTime.options) {
        if (option.value === '') continue;
        const slot = currentSlots === null ? null : currentSlots[option.value.slice(0, 5)];
        const remaining = slot ? slot.remaining : null;
        option.disabled = !Number.isInteger(guests) || guests < 1
            || (currentSlots !== null && (remaining === null || remaining < guests));
        const baseLabel = option.dataset.timeLabel;
        option.textContent = remaining === null
            ? baseLabel
            : `${baseLabel} · ${remaining} seats left`;
    }

    const selected = reservationTime.selectedOptions[0];
    if (selected?.disabled) reservationTime.value = '';
}

async function loadReservationAvailability() {
    availabilityRequest?.abort();
    currentSlots = {};
    reservationTime.value = '';

    if (!reservationDate.value) {
        reservationTime.disabled = true;
        reservationTime.options[0].textContent = 'Choose a date first';
        availabilityNote.textContent = 'Choose a date to check current capacity for each hour.';
        updateReservationOptions();
        return;
    }

    availabilityRequest = new AbortController();
    reservationTime.disabled = true;
    reservationTime.options[0].textContent = 'Checking times…';
    availabilityNote.textContent = 'Checking live table availability…';

    try {
        const response = await fetch(
            `actions/reservation-availability.php?date=${encodeURIComponent(reservationDate.value)}`,
            { headers: { Accept: 'application/json' }, signal: availabilityRequest.signal }
        );
        const result = await response.json();
        if (!response.ok || !result.slots) {
            throw new Error(result.error || 'Live availability is temporarily unavailable.');
        }

        currentSlots = result.slots;
        reservationTime.disabled = false;
        reservationTime.options[0].textContent = 'Choose a time';
        updateReservationOptions();
        const openSlots = Object.values(currentSlots).filter((slot) => slot.available).length;
        availabilityNote.textContent = openSlots
            ? `${openSlots} of 13 hourly slots have seats available. Final capacity is confirmed when you request.`
            : 'No future times have seats available on this date. Please choose another date.';
    } catch (error) {
        if (error.name === 'AbortError') return;
        currentSlots = null;
        reservationTime.disabled = false;
        reservationTime.options[0].textContent = 'Choose a time';
        updateReservationOptions();
        availabilityNote.textContent = error.message || 'Could not load live availability. You can still submit a request.';
    }
}

reservationDate.addEventListener('change', loadReservationAvailability);
guestCount.addEventListener('input', updateReservationOptions);
guestCount.addEventListener('change', updateReservationOptions);
loadReservationAvailability();
