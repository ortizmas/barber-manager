const normalizeSearch = value => value.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLocaleLowerCase('pt-BR').trim();

for (const form of document.querySelectorAll('[data-booking-catalogue]')) {
    const options = [...form.querySelectorAll('[data-service-option]')].map(label => ({
        label,
        input: label.querySelector('input'),
        name: normalizeSearch(label.dataset.serviceOption),
    }));
    const help = form.querySelector('[data-service-help]');
    const search = form.querySelector('[data-service-search]');
    const searchControls = form.querySelector('[data-service-search-controls]');
    const toggle = form.querySelector('[data-service-toggle]');
    const previewSize = 10;
    let showAll = false;

    const updateServices = () => {
        const professional = form.querySelector('[name="professional_id"]:checked');
        const serviceIds = new Set(professional?.dataset.services.split(',') ?? []);
        const query = normalizeSearch(search.value);
        const eligibleServices = options.filter(option => serviceIds.has(option.input.value));
        const matching = eligibleServices.filter(option => option.name.includes(query));
        const visible = new Set(query || showAll ? matching : matching.slice(0, previewSize));
        const selected = options.find(option => option.input.checked && serviceIds.has(option.input.value));

        if (selected) visible.add(selected);
        for (const option of options) {
            if (!serviceIds.has(option.input.value)) option.input.checked = false;
            option.label.hidden = !visible.has(option);
            option.input.disabled = option.label.hidden;
        }

        searchControls.hidden = eligibleServices.length <= previewSize;
        search.setCustomValidity(professional && query && !matching.length && !selected ? 'Busque outro serviço.' : '');
        toggle.hidden = Boolean(query) || matching.length <= previewSize;
        toggle.textContent = showAll ? 'Ver menos serviços' : 'Ver todos os serviços';
        help.hidden = false;
        if (!professional) {
            help.textContent = 'Escolha um profissional para ver os serviços que ele oferece.';
        } else if (query) {
            help.textContent = matching.length ? `${matching.length} serviço(s) encontrado(s).` : 'Nenhum serviço encontrado.';
        } else {
            help.hidden = true;
            help.textContent = '';
        }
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

    search.addEventListener('input', updateServices);
    toggle.addEventListener('click', () => {
        showAll = !showAll;
        updateServices();
    });
    form.addEventListener('change', event => {
        if (event.target.name === 'professional_id') {
            search.value = '';
            showAll = false;
        }
        refresh();
    });
    window.addEventListener('pageshow', refresh);
}
