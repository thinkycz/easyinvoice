export async function workspaceRequest(path: string, data: unknown) {
    const cookie = document.cookie
        .split('; ')
        .find((row) => row.startsWith('XSRF-TOKEN='));
    return fetch(path, {
        method: 'POST',
        headers: {
            'X-XSRF-TOKEN': decodeURIComponent(cookie?.slice(11) ?? ''),
            'Content-Type': 'application/json',
            Accept: 'application/json',
        },
        body: JSON.stringify(data),
        cache: 'no-store',
    });
}
