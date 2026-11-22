// The editor's small lookups (people, standards) are plain JSON requests, not
// Inertia visits. Laravel puts its CSRF token in the XSRF-TOKEN cookie.
const xsrf = () => {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
};

export const getJson = async (url, params = {}) => {
    const query = new URLSearchParams(params).toString();
    const response = await fetch(query ? `${url}?${query}` : url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });

    if (!response.ok) throw new Error(`Request failed (${response.status})`);

    return response.json();
};

export const postJson = async (url, body = {}) => {
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrf() },
        body: JSON.stringify(body),
    });

    if (!response.ok) throw new Error(`Request failed (${response.status})`);

    return response.json();
};
