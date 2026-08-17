document.addEventListener("DOMContentLoaded", function() {
    // Find the hamburger button and the links container
    const hamburger = document.querySelector(".hamburger");
    const navLinks = document.querySelector(".navbar-links");

    // If both exist on the page, listen for a click
    if (hamburger && navLinks) {
        hamburger.addEventListener("click", function() {
            // Toggle the 'active' class on and off
            navLinks.classList.toggle("active");
            
            // Optional: Change the icon from hamburger to an X when open
            if (navLinks.classList.contains("active")) {
                hamburger.innerHTML = "✖"; // Close icon
            } else {
                hamburger.innerHTML = "☰"; // Hamburger icon
            }
        });
    }
});