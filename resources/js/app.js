import './bootstrap';
import { createApp } from 'vue';
import BookingSelector from './components/BookingSelector.vue';

const bookingRoot = document.querySelector('#booking-vue');
if (bookingRoot) {
    createApp(BookingSelector, {
        ticketId: bookingRoot.dataset.ticketId,
        locationId: bookingRoot.dataset.locationId,
        initialDate: bookingRoot.dataset.initialDate,
        initialSlotId: bookingRoot.dataset.initialSlotId,
        basePrice: Number(bookingRoot.dataset.basePrice || 0),
        surchargeRate: Number(bookingRoot.dataset.surchargeRate || 0),
        ticketTypes: JSON.parse(bookingRoot.dataset.ticketTypes || '[]'),
        slotsUrl: bookingRoot.dataset.slotsUrl,
    }).mount(bookingRoot);
}
