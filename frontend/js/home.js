/* =========================================
   T@ke9ine
   HOMEPAGE JAVASCRIPT
========================================= */

document.addEventListener("DOMContentLoaded", () => {
    const currentYear = document.getElementById("current-year");
    if (currentYear) {
        currentYear.textContent = String(new Date().getFullYear());
    }

    const trigger = document.getElementById("rate-us-trigger");
    const dialog = document.getElementById("rate-us-dialog");
    const closeButton = document.getElementById("rate-us-close");
    const form = document.getElementById("rate-us-form");
    const stars = Array.from(document.querySelectorAll(".rate-us-star"));
    const selectionText = document.getElementById("rate-us-selection");
    const submitButton = document.getElementById("rate-us-submit");

    if (!trigger || !dialog || !closeButton || !form || !selectionText || !submitButton) {
        return;
    }

    let selectedRating = 0;

    const updateStars = (rating) => {
        selectedRating = rating;
        stars.forEach((star) => {
            const isSelected = Number(star.dataset.rating) <= rating;
            star.classList.toggle("is-selected", isSelected);
            star.setAttribute("aria-checked", String(Number(star.dataset.rating) === rating));
        });

        selectionText.textContent = rating
            ? `${rating} out of 5 stars selected`
            : "Select a rating";
        submitButton.disabled = rating === 0;
    };

    trigger.addEventListener("click", () => {
        dialog.showModal();
    });

    closeButton.addEventListener("click", () => {
        dialog.close();
    });

    dialog.addEventListener("click", (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });

    stars.forEach((star) => {
        star.addEventListener("click", () => {
            updateStars(Number(star.dataset.rating));
        });
    });

    form.addEventListener("submit", (event) => {
        event.preventDefault();
        if (selectedRating > 0) {
            window.location.href = `reviews.php?rating=${selectedRating}`;
        }
    });
});
