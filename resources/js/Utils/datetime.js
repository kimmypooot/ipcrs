// Publish times travel as ISO-8601 instants and show in the browser's own
// time, in the format a datetime-local input wants.
export const toLocalInput = (iso) => {
    if (!iso) {
        return '';
    }

    const date = new Date(iso);
    const pad = (n) => String(n).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
};

export const fromLocalInput = (value) => (value ? new Date(value).toISOString() : '');

export const formatWhen = (iso) =>
    iso ? new Date(iso).toLocaleString('en-PH', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Manila' }) : '';

// "March 2, 2026", in Manila time, for dates the public reads.
export const formatLongDate = (iso) =>
    iso ? new Date(iso).toLocaleDateString('en-PH', { year: 'numeric', month: 'long', day: 'numeric', timeZone: 'Asia/Manila' }) : '';
