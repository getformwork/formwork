document.querySelectorAll("[data-toggle]").forEach((toggle) => {
    const target = document.getElementById(toggle.dataset.toggle);

    toggle.addEventListener("click", () => {
        const expanded = target.classList.toggle("menu-expanded");
        toggle.setAttribute("aria-expanded", String(expanded));
    });
});
