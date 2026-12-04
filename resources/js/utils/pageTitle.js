// Judul halaman dipakai topbar dan document.title; route manajemen menentukannya dari section.
export const pageTitle = (route) =>
    typeof route.meta.title === "function"
        ? route.meta.title(route)
        : route.meta.title;
