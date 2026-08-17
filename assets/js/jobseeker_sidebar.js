document.addEventListener("DOMContentLoaded", function () {
    const toggleBtn = document.getElementById("sidebar-toggle-btn");
    const sidebar = document.getElementById("jobseeker-sidebar");
    const overlay = document.getElementById("sidebar-overlay");

    if (!toggleBtn || !sidebar || !overlay) {
        return;
    }

    function openSidebar() {
        sidebar.classList.add("open");
        overlay.classList.add("active");
        toggleBtn.setAttribute("aria-expanded", "true");
    }

    function closeSidebar() {
        sidebar.classList.remove("open");
        overlay.classList.remove("active");
        toggleBtn.setAttribute("aria-expanded", "false");
    }

    toggleBtn.addEventListener("click", function () {
        if (sidebar.classList.contains("open")) {
            closeSidebar();
        } else {
            openSidebar();
        }
    });

    // Tapping the dimmed backdrop closes the drawer
    overlay.addEventListener("click", closeSidebar);

    // Closing on navigation click keeps the drawer from staying open
    // when the user taps a link and the next page loads
    sidebar.querySelectorAll(".sidebar-link").forEach(function (link) {
        link.addEventListener("click", closeSidebar);
    });

    // Collapse the drawer automatically if the viewport is resized back to desktop
    window.addEventListener("resize", function () {
        if (window.innerWidth > 900) {
            closeSidebar();
        }
    });
});
