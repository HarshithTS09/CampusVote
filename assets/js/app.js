/**
 * CampusVote - Frontend Interactions
 * Handles responsive navigation toggling and clean menu state.
 */

document.addEventListener('DOMContentLoaded', () => {
    const navToggle = document.getElementById('navToggle');
    const primaryNav = document.getElementById('primaryNav');

    if (!navToggle || !primaryNav) {
        return;
    }

    navToggle.addEventListener('click', () => {
        const isOpen = primaryNav.classList.toggle('is-open');
        navToggle.setAttribute('aria-expanded', String(isOpen));
    });

    // Close mobile menu when a navigation link is clicked
    primaryNav.querySelectorAll('a').forEach((link) => {
        link.addEventListener('click', () => {
            if (primaryNav.classList.contains('is-open')) {
                primaryNav.classList.remove('is-open');
                navToggle.setAttribute('aria-expanded', 'false');
            }
        });
    });
});

    // Confirmation prompt for destructive actions
    document.querySelectorAll('[data-confirm]').forEach((element) => {
        element.addEventListener('click', (event) => {
            const message = element.getAttribute('data-confirm') || 'Are you sure you want to proceed?';
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });

    // Require candidate selection before confirming ballot submission
    const ballotForm = document.getElementById('ballotForm');
    if (ballotForm) {
        const submitBtn = ballotForm.querySelector('button[type="submit"]');
        if (submitBtn) {
            submitBtn.addEventListener('click', (event) => {
                const selected = ballotForm.querySelector('input[name="candidate_id"]:checked');
                if (!selected) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    window.alert('Please select a candidate before submitting your ballot.');
                }
            }, true);
        }
    }
