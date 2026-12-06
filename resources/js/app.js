for (const form of document.querySelectorAll('[data-booking-catalogue]')) {
    const options = form.querySelectorAll('[data-service-option]');
    const help = form.querySelector('[data-service-help]');

    const updateServices = () => {
        const professional = form.querySelector('[name="professional_id"]:checked');
        const services = professional?.dataset.services.split(',') ?? [];

        for (const option of options) {
            const input = option.querySelector('input');
            const available = services.includes(input.value);
            option.hidden = !available;
            input.disabled = !available;
            if (!available) input.checked = false;
        }

        help.hidden = Boolean(professional);
        help.textContent = professional ? '' : 'Escolha um profissional para ver os serviços que ele oferece.';
    };

    const results = document.getElementById('horarios');
    const notice = form.querySelector('[data-booking-search-notice]');
    const selection = () => new URLSearchParams(new FormData(form)).toString();

    updateServices();
    const originalSelection = selection();

    const refresh = () => {
        updateServices();
        if (results) {
            results.hidden = selection() !== originalSelection;
            notice.hidden = !results.hidden;
        }
    };

    form.addEventListener('change', refresh);
    window.addEventListener('pageshow', refresh);
}
