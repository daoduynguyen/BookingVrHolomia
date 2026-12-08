<script setup>
import { computed, onMounted, ref, watch } from 'vue';

const props = defineProps({
    ticketId: String,
    locationId: String,
    initialDate: String,
    initialSlotId: String,
    basePrice: Number,
    surchargeRate: { type: Number, default: 0 },
    ticketTypes: { type: Array, default: () => [] },
    slotsUrl: String,
});

// Ngày theo giờ máy khách; toISOString() đổi sang UTC nên ở Việt Nam bị lùi một ngày.
function localDate(value) {
    return `${value.getFullYear()}-${String(value.getMonth() + 1).padStart(2, '0')}-${String(value.getDate()).padStart(2, '0')}`;
}
const date = ref(props.initialDate || localDate(new Date()));
const slotId = ref(props.initialSlotId || '');
const slots = ref([]);
const loading = ref(false);
const error = ref('');
const quantities = ref(Object.fromEntries(props.ticketTypes.map((type, index) => [type.name, index === 0 ? 1 : 0])));
if (!props.ticketTypes.length) quantities.value.default = 1;

const dates = computed(() => Array.from({ length: 6 }, (_, offset) => {
    const value = new Date();
    value.setHours(0, 0, 0, 0);
    value.setDate(value.getDate() + offset);
    return {
        value: localDate(value),
        day: offset === 0 ? 'Hôm nay' : new Intl.DateTimeFormat('vi-VN', { weekday: 'short' }).format(value),
        label: `${String(value.getDate()).padStart(2, '0')}/${String(value.getMonth() + 1).padStart(2, '0')}`,
    };
}));
const totalQuantity = computed(() => Object.values(quantities.value).reduce((sum, value) => sum + Number(value || 0), 0));
const totalPrice = computed(() => {
    const weekend = [0, 6].includes(new Date(`${date.value}T00:00:00`).getDay());
    const rate = weekend ? 1 + Number(props.surchargeRate || 0) : 1;
    if (!props.ticketTypes.length) return Number(props.basePrice || 0) * Number(quantities.value.default || 0) * rate;
    return props.ticketTypes.reduce((sum, type) => sum + Number(type.price || 0) * Number(quantities.value[type.name] || 0) * rate, 0);
});

function formatMoney(value) { return `${Math.round(value).toLocaleString('vi-VN')}đ`; }
function updateSummaryDom() {
    const location = document.querySelector('#location_id option:checked')?.textContent.trim() || 'Chưa chọn';
    const selectedSlot = slots.value.find(slot => String(slot.id) === String(slotId.value));
    const slotText = selectedSlot?.label?.replace(/\s*\(Còn.*$/, '').trim() || 'Chưa chọn';
    const lineItems = props.ticketTypes.length
        ? props.ticketTypes.filter(type => Number(quantities.value[type.name] || 0) > 0).map(type => `${type.name} x${quantities.value[type.name]}`).join(' · ')
        : `Vé trải nghiệm x${quantities.value.default || 0}`;
    const setText = (selector, text) => { const node = document.querySelector(selector); if (node) node.textContent = text; };
    setText('#summary-location', location);
    setText('#summary-slot', slotText);
    setText('#summary-ticket-list', lineItems);
    setText('#display-qty', `Số lượng: ${totalQuantity.value}`);
    setText('#calc-qty', totalQuantity.value);
    setText('#temp-total', formatMoney(totalPrice.value));
    setText('#final-total', formatMoney(totalPrice.value));
    setText('#summary-deposit', formatMoney(totalPrice.value * .3));
}

function sync(name, value) {
    const input = document.querySelector(`[data-vue-sync="${name}"]`);
    if (input) input.value = value;
    if (name === 'booking_date' && document.querySelector('#booking_date')) document.querySelector('#booking_date').value = value;
    if (name === 'slot_id' && document.querySelector('#slot_id')) {
        const select = document.querySelector('#slot_id');
        if (!select.querySelector(`option[value="${value}"]`)) {
            const option = new Option('Đã chọn khung giờ', value, true, true);
            select.appendChild(option);
        }
        select.value = value;
    }
    if (name.startsWith('quantity:')) {
        const typeName = name.slice(9);
        const legacy = document.querySelector(`.ticket-qty-input[data-name="${CSS.escape(typeName)}"]`);
        if (legacy) legacy.value = value;
    }
    document.dispatchEvent(new Event('booking:changed'));
}
function setDate(value) { date.value = value; sync('booking_date', value); }
function setSlot(slot) { slotId.value = String(slot.id); sync('slot_id', slot.id); updateSummaryDom(); }
function changeQuantity(name, delta, max = 50) {
    quantities.value[name] = Math.max(0, Math.min(max, Number(quantities.value[name] || 0) + delta));
    sync(`quantity:${name}`, quantities.value[name]);
    sync('quantity', totalQuantity.value);
    updateSummaryDom();
}
function continueToCustomerInfo() {
    document.querySelector('.wizard-next[data-next="4"]')?.click();
}
async function loadSlots() {
    loading.value = true;
    error.value = '';
    try {
        const url = new URL(props.slotsUrl, window.location.origin);
        url.searchParams.set('ticket_id', props.ticketId);
        url.searchParams.set('date', date.value);
        url.searchParams.set('location_id', props.locationId || '');
        const response = await fetch(url);
        if (!response.ok) throw new Error('Không tải được khung giờ');
        slots.value = await response.json();
        const selected = slots.value.find(slot => String(slot.id) === String(slotId.value));
        if (!selected && slots.value.length) setSlot(slots.value[0]);
        updateSummaryDom();
    } catch (e) {
        slots.value = [];
        error.value = e.message;
    } finally { loading.value = false; }
}
watch(date, loadSlots);
onMounted(() => {
    sync('booking_date', date.value);
    sync('quantity', totalQuantity.value);
    loadSlots();
    updateSummaryDom();
});
watch([date, totalQuantity], updateSummaryDom);
</script>

<template>
    <section class="vue-booking-selector">
        <input type="hidden" name="booking_date" data-vue-sync="booking_date" :value="date">
        <input type="hidden" name="slot_id" data-vue-sync="slot_id" :value="slotId">
        <input v-for="type in ticketTypes" :key="`sync-${type.name}`" type="hidden" :name="`ticket_types[${type.name}]`" :value="quantities[type.name]" :data-vue-sync="`quantity:${type.name}`">
        <input type="hidden" name="quantity" data-vue-sync="quantity" :value="totalQuantity">
        <div class="vue-step-heading"><span>2</span><div><h3>Chọn Ngày & Khung Giờ Vận Hành</h3><p>Chọn ngày trải nghiệm và khung giờ còn thiết bị.</p></div></div>
        <label class="vue-label">Ngày trải nghiệm</label>
        <div class="vue-date-grid">
            <button v-for="item in dates" :key="item.value" type="button" :class="['vue-date-card', { selected: date === item.value }]" @click="setDate(item.value)">
                <small>{{ item.day }}</small><strong>{{ item.label }}</strong>
            </button>
        </div>
        <div class="vue-slot-title"><span>Khung giờ khả dụng</span><small> Tự động khóa khi đủ thiết bị</small><em>● Còn trống</em></div>
        <div v-if="loading" class="vue-loading">Đang tải khung giờ...</div>
        <div v-else-if="error" class="vue-error">{{ error }}</div>
        <div v-else class="vue-slot-grid">
            <button v-for="slot in slots" :key="slot.id" type="button" :class="['vue-slot-card', { selected: String(slot.id) === String(slotId), nearly: slot.available <= 2, full: slot.available <= 0 }]" @click="setSlot(slot)">
                <strong>{{ slot.label.split(' - ')[0] }}</strong><small>Còn {{ slot.available }} chỗ</small>
            </button>
        </div>
        <div class="vue-step-heading vue-quantity-heading"><span>3</span><div><h3>Cơ Cấu Nhóm & Tùy Chọn</h3><p>Chọn số lượng vé cho trải nghiệm.</p></div></div>
        <div v-for="type in ticketTypes" :key="type.name" class="vue-ticket-row"><div><strong>{{ type.name }}</strong><small>{{ Number(type.price).toLocaleString('vi-VN') }}đ / người</small></div><div class="vue-quantity"><button type="button" @click="changeQuantity(type.name, -1)">−</button><b>{{ quantities[type.name] }}</b><button type="button" @click="changeQuantity(type.name, 1)">+</button></div></div>
        <div v-if="!ticketTypes.length" class="vue-ticket-row"><div><strong>Vé trải nghiệm</strong><small>{{ basePrice.toLocaleString('vi-VN') }}đ / người</small></div><div class="vue-quantity"><button type="button" @click="changeQuantity('default', -1)">−</button><b>{{ quantities.default }}</b><button type="button" @click="changeQuantity('default', 1)">+</button></div></div>
        <div class="vue-next-row"><button type="button" class="btn btn-primary" @click="continueToCustomerInfo">Tiếp tục: Nhập thông tin <i class="bi bi-arrow-right ms-2"></i></button></div>
    </section>
</template>
