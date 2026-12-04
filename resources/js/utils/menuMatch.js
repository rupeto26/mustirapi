// Menentukan satu tautan menu yang paling cocok dengan halaman aktif:
// kecocokan query (mis. klasifikasi tertentu) mengalahkan kecocokan awalan path.
function score(to, route) {
    const url = new URL(to, window.location.origin);
    const params = [...url.searchParams.entries()];
    const exact = route.path === url.pathname;
    const prefix = route.path.startsWith(url.pathname + "/");
    if (!exact && !prefix) return -1;
    if (params.some(([k, v]) => String(route.query[k] ?? "") !== v)) return -1;
    if (!params.length && route.query.category_id && url.pathname === "/arsip")
        return 1;

    return params.length * 1000 + url.pathname.length * (exact ? 2 : 1);
}

export function currentMenuLink(menu, route) {
    let best = null;
    let bestScore = 0;
    for (const item of menu) {
        const links =
            item.kind === "group"
                ? item.children.map((child) => ({ ...child, group: item.id }))
                : [item];
        for (const link of links) {
            if (!link.to) continue;
            const s = score(link.to, route);
            if (s > bestScore) [best, bestScore] = [link, s];
        }
    }

    return best;
}
