import TomSelect from 'tom-select';
(function () {
    if (window.__mileoReportAppInstalled) return;
    window.__mileoReportAppInstalled = true;

    document.addEventListener('DOMContentLoaded', () => {
        initGlobalApp();
        initReportFeatures();
        initReadonlyReportFeatures();
    });

    document.addEventListener('assistant:preview-loaded', async () => {
        waitForGoogleMaps(async () => {
            const previewZone = document.getElementById('preview-zone');

            if (previewZone) {
                previewZone.classList.add('loading');
            }

            await processAssistantPreviewCalendarLines();

            if (previewZone) {
                previewZone.classList.remove('loading');
            }
        });
    });

    /* =========================================================
     * INIT
     * ========================================================= */

    function initGlobalApp() {
        initTooltips();
    }

    const MONTH_ORDER = [
        'January', 'February', 'March', 'April', 'May', 'June',
        'July', 'August', 'September', 'October', 'November', 'December'
    ];

    function initNewReportPeriodFilter() {
        const yearSelect = document.getElementById('Report_Year_year');
        const periodSelect = document.getElementById('Report_Period');

        if (!yearSelect || !periodSelect) {
            return;
        }

        let existingPeriods = {};

        try {
            existingPeriods = JSON.parse(periodSelect.dataset.existingPeriods || '{}');
        } catch (e) {
            existingPeriods = {};
        }

        const monthLabels = {
            January: 'Janvier', February: 'Février', March: 'Mars', April: 'Avril',
            May: 'Mai', June: 'Juin', July: 'Juillet', August: 'Août',
            September: 'Septembre', October: 'Octobre', November: 'Novembre', December: 'Décembre'
        };

        const MONTH_ORDER = Object.keys(monthLabels);

        function applyFilter(retries = 0) {
            const ts = periodSelect.tomselect;

            // Le widget EasyAdmin s'initialise après le DOMContentLoaded,
            // on retente quelques fois si besoin.
            if (!ts) {
                if (retries < 20) {
                    setTimeout(() => applyFilter(retries + 1), 100);
                }
                return;
            }

            const takenMonths = existingPeriods[yearSelect.value] || [];
            const currentValue = ts.getValue();

            // On réinitialise la liste complète des mois...
            ts.clearOptions();
            MONTH_ORDER.forEach((value) => {
                ts.addOption({ value, text: monthLabels[value] });
            });

            // ...puis on retire ceux déjà utilisés pour l'année sélectionnée
            takenMonths.forEach((monthIndex) => {
                const value = MONTH_ORDER[monthIndex - 1];
                if (value) {
                    ts.removeOption(value);
                }
            });

            // Si le mois actuellement sélectionné devient indisponible, on vide le champ
            if (currentValue && takenMonths.includes(MONTH_ORDER.indexOf(currentValue) + 1)) {
                ts.clear();
            }

            ts.refreshOptions(false);
        }

        yearSelect.addEventListener('change', () => applyFilter());
        applyFilter();
    }

    function initReportFeatures() {

        initAssistantTomSelect(document);
        observeAssistantFormTomSelect();

        hideAndPresetDateFields();
        hideFavoritesField();
        initNewReportPeriodFilter();

        waitForGoogleMaps(() => {
            initAutocomplete(document);
        });

        dateTypeRange();

        delegate(document, 'change', '#filters_Period_value', () => {
            document.getElementById('filters')?.submit();
        });

        delegate(document, 'change', '#filters_period_value', () => {
            document.getElementById('filters')?.submit();
        });

        delegate(document, 'click', '.field-collection-delete-button', () => {
            delay(() => {
                totalForReport();
            }, 100);
        });

        delegate(document, 'click', '.field-collection-add-button', () => {
            waitForGoogleMaps(() => {
                initAutocomplete(document);
            });
            dateTypeRange();

            delay(() => {
                totalForReport();
            }, 100);
        });

        delegate(document, 'change', '.report_start_date', () => {
            dateTypeRange();
        });

        delegate(document, 'change', '.report_end_date', () => {
            dateTypeRange();
        });

        delegate(document, 'change', '.lines_start, .lines_end', (e, target) => {
            const form = target.closest('form');
            const distance = form?.querySelector('.report_km');
            const dpt = form?.querySelector('.lines_start');
            const arv = form?.querySelector('.lines_end');

            delay(() => {
                calculDistance(null, distance, dpt, arv);
            }, 400);
        });

        delegate(document, 'change', '.report_lines_start, .report_lines_end', (e, target) => {
            const line = getLineContainer(target);
            const distance = line?.querySelector('.report_lines_km');
            const dpt = line?.querySelector('.report_lines_start');
            const arv = line?.querySelector('.report_lines_end');

            delay(() => {
                calculDistance(line, distance, dpt, arv);
            }, 400);
        });

        delegate(document, 'change', '.report_is_return', () => {
            calculTotalLineKm(null);
        });

        delegate(document, 'change', '.report_lines_is_return', (e, target) => {
            const line = getLineContainer(target);
            calculTotalLineKm(line);
        });

        delegate(document, 'change', '.report_scale', () => {
            requestForGeneratingAmount();
        });

        delegate(document, 'focusout', '.report_scale', () => {
            requestForGeneratingAmount();
        });

        delegate(document, 'change', '.report_lines_scale', (e, target) => {
            const line = getLineContainer(target);
            requestForGeneratingAmount(line);
        });

        delegate(document, 'change', '.report_vehicule', () => {
            requestForGeneratingAmount(null);
        });

        delegate(document, 'change', '.report_lines_vehicule', (e, target) => {
            const line = getLineContainer(target);
            requestForGeneratingAmount(line);
        });

        delegate(document, 'change', '.vehicule_type', async (e, target) => {
            await requestDependentChange(
                target,
                '.vehicule_brand',
                url_vehicule_change_type
            );

            await requestDependentChange(
                target,
                '.vehicule_power',
                url_vehicule_change_type
            );

            const form = target.closest('form');

            form?.querySelector('.vehicule_power')?.dispatchEvent(
                new Event('change', { bubbles: true })
            );
        });

        delegate(document, 'change', '.vehicule_power', (e, target) => {
            requestDependentChange(target, '.vehicule_scale', url_vehicule_change_power);
        });

        delegate(document, 'click', '.popup-fav-start', (e, target) => {
            e.preventDefault();
            e.stopPropagation();

            const form = target.closest('form');
            const field = form?.querySelector('.lines_start');

            favoriteModal(target, url_popup_fav_start, field, null);
        });

        delegate(document, 'click', '.js-use-default-start', (e, target) => {
            e.preventDefault();

            const address = (target.dataset.defaultAddress || '').trim();
            const line = getLineContainer(target);

            const startField =
                line?.querySelector('.report_lines_start')
                ?? target.closest('form')?.querySelector('.lines_start');

            if (!address || !startField) {
                return;
            }

            // Préremplir sans déclencher Google Autocomplete
            setFavoriteValue(startField, address);

            // Récupérer les champs nécessaires au calcul
            const context = resolveFavoriteContext(startField, line);

            // Recalculer les kilomètres
            calculDistance(
                context.line,
                context.distance,
                context.dpt,
                context.arv
            );
        });

        delegate(document, 'click', '.popup-fav-lines-start', (e, target) => {
            e.preventDefault();
            e.stopPropagation();

            const line = getLineContainer(target);
            const field = line?.querySelector('.report_lines_start');

            favoriteModal(target, url_popup_fav_lines_start, field, line);
        });

        delegate(document, 'click', '.popup-fav-end', (e, target) => {
            e.preventDefault();
            e.stopPropagation();

            const form = target.closest('form');
            const field = form?.querySelector('.lines_end');

            favoriteModal(target, url_popup_fav_end, field, null);
        });

        delegate(document, 'click', '.popup-fav-lines-end', (e, target) => {
            e.preventDefault();
            e.stopPropagation();

            const line = getLineContainer(target);
            const field = line?.querySelector('.report_lines_end');

            favoriteModal(target, url_popup_fav_lines_end, field, line);
        });

        delegate(document, 'change', '.form_scale', (e, target) => {
            const form = target.closest('form');
            const currentValue = target.value;
            const previousValue = target.dataset.previousValue ?? currentValue;

            const content = `
                <p><i class="fa-solid fa-triangle-exclamation"></i> Le changement de barème sera appliqué au rapport annuel ainsi qu'aux rapports provisionnels de l'année fiscale.</p>
                <p>Si vous souhaitez conserver une copie de vos rapports provisionnels de l'année, cliquez sur Annuler et téléchargez-les avant d'appliquer la modification de barème.</p>
                <button type="button" class="btn btn-secondary do_not_change_scale" data-bs-dismiss="modal">Annuler</button>
                <button type="button" class="btn btn-primary confirm_change_scale ms-2">Confirmer</button>
            `;

            doModal('Veuillez confirmer cette action', content, null, {
                size: 'lg',
                scrollable: false,
                centered: true
            });

            const modalEl = document.getElementById('dynamicModal');
            if (!modalEl) return;

            const onClick = (evt) => {
                const confirmBtn = evt.target.closest('.confirm_change_scale');
                if (confirmBtn) {
                    confirmBtn.disabled = true;
                    if (!confirmBtn.querySelector('.spinner-border')) {
                        confirmBtn.insertAdjacentHTML(
                            'beforeend',
                            ' <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>'
                        );
                    }
                    form?.submit();
                    return;
                }

                const cancelBtn = evt.target.closest('.do_not_change_scale');
                if (cancelBtn) {
                    target.value = previousValue;
                }
            };

            modalEl.addEventListener('click', onClick, { once: true });
        });

        delegate(document, 'focus', '.form_scale', (e, target) => {
            target.dataset.previousValue = target.value;
        });

        delegate(document, 'click', '.js-add-address', () => {
            doModal(
                'Ajouter une adresse dans mon carnet d\'adresses',
                `
                    <form class="js-new-address-form">
                        <div class="mb-3">
                            <label class="form-label required">Nom</label>
                            <input type="text"
                                class="form-control js-new-address-name"
                                placeholder="Maison, Client, Bureau..."
                                required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label required">Adresse</label>
                            <input type="text"
                                class="form-control autocomplete js-new-address-value"
                                placeholder="Saisir une adresse"
                                required>
                        </div>
                    </form>

                    <div class="text-end">
                        <button type="button"
                                class="btn btn-secondary"
                                data-bs-dismiss="modal">
                            Annuler
                        </button>

                        <button type="button"
                                class="btn btn-primary js-save-new-address">
                            Enregistrer
                        </button>
                    </div>
                `,
                null,
                {
                    centered: true
                }
            );

            setTimeout(() => {
                waitForGoogleMaps(() => {
                    initAutocomplete(document.getElementById('dynamicModal'));
                });
            }, 100);
        });

        delegate(document, 'click', '.js-save-new-address', async () => {
            const form = document.querySelector('.js-new-address-form');

            if (!form.reportValidity()) {
                return;
            }
            const name =
                document.querySelector('.js-new-address-name')?.value;

            const address =
                document.querySelector('.js-new-address-value')?.value;

            if (!name || !address) {
                return;
            }

            const response = await fetch('/app/address/favorite/create', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    name,
                    address
                })
            });

            const data = await response.json();

            if (!data.success) {
                return;
            }

	        /* reload assistant form */
            var radioButton = document.getElementById('assistant_ai_action_3');
            
            const changeEvent = new Event('change', {
                bubbles: true, // Permet à l'événement de remonter dans le DOM
                cancelable: true
            });

            radioButton.dispatchEvent(changeEvent);  
            /* reload assistant form */ 

            bootstrap.Modal.getInstance(
                document.getElementById('dynamicModal')
            )?.hide();
        });

        // Empêcher l'enregistrement si les kilomètres sont en cours de calcul
        document.addEventListener('submit', (event) => {
            const form = event.target;

            const fields = form.querySelectorAll(
                '.report_km_total, .report_lines_km_total'
            );

            if (!fields.length) return;

            const notReady = Array.from(fields).some(field =>
                field.classList.contains('loading') ||
                field.value.trim() === ''
            );

            if (notReady) {
                event.preventDefault();
                event.stopImmediatePropagation();

                alert('Veuillez attendre la fin du calcul des kilomètres avant d’enregistrer.');
            }
        }, true);
    }

    function initReadonlyReportFeatures() {
        if (!getReadonlyContainer()) return;

        bindReadonlyContainerEvents();
        bindReadonlyPanelEvents();
        bindReadonlyWindowMessageEvents();
        bindReadonlyIframeRedirectFallback();

        applyReadonlySearchFilter();
        updateReadonlyBatchSelection();
        updateReadonlyStats();
    }

    function initAssistantTomSelect(root = document) {

        qsa('.js-calendar-start-address', root).forEach((el) => {

            if (el.tomselect) {
                return;
            }

            if (typeof TomSelect === 'undefined') {
                console.warn('TomSelect non chargé');
                return;
            }

            new TomSelect(el, {
                create: false,
                allowEmptyOption: true,
                maxOptions: 500,
                placeholder: 'Rechercher une adresse favorite',
                searchField: ['text']
            });
        });
    }

    function initVehiculeTomSelect(el) {
        if (!el || el.tomselect || !el.matches('select')) {
            return;
        }

        if (!el.matches('.vehicule_brand')) {
            return;
        }

        new TomSelect(el, {
            create: false,
            allowEmptyOption: true,
            maxOptions: null,
            searchField: ['text'],
            placeholder: 'Rechercher une marque',
        });
    }

    function observeAssistantFormTomSelect() {
        if (document.body.dataset.tomObserver === '1') {
            return;
        }

        document.body.dataset.tomObserver = '1';

        const observer = new MutationObserver(() => {
            const field = document.querySelector('.js-calendar-start-address');

            if (!field || field.tomselect) {
                return;
            }


            observer.disconnect();
            document.body.dataset.tomObserver = '0';

            initAssistantTomSelect(document);
        });

        observer.observe(document.body, {
            childList: true,
            subtree: true
        });
    }

    /* =========================================================
     * HELPERS DOM
     * ========================================================= */

    function qs(selector, root = document) {
        return root.querySelector(selector);
    }

    function qsa(selector, root = document) {
        return Array.from(root.querySelectorAll(selector));
    }

    function delegate(root, eventName, selector, handler) {
        root.addEventListener(eventName, (event) => {
            const target = event.target.closest(selector);
            if (!target || !root.contains(target)) {
                return;
            }
            handler(event, target);
        });
    }

    function parseHTML(html) {
        const parser = new DOMParser();
        return parser.parseFromString(html, 'text/html');
    }

    function setFieldValue(field, value) {
        if (!field) return;
        field.value = value;
        field.setAttribute('value', value);
    }

    function addLoading(el) {
        el?.classList.add('loading');
    }

    function removeLoading(el) {
        el?.classList.remove('loading');
    }

    function getLineContainer(el) {
        return (
            el.closest('[data-collection-item]') ||
            el.closest('.field-collection-item') ||
            el.closest('.ea-form-collection-items .field-collection-item') ||
            el.closest('.report-line-row') ||
            null
        );
    }

    function getFieldValue(field) {
        if (!field) {
            return '';
        }

        if (field.matches('select, input, textarea')) {
            return field.value ?? '';
        }

        const realField = field.querySelector('select, input, textarea');
        return realField ? (realField.value ?? '') : '';
    }

    function getInputValue(target) {
        if (!target) {
            return '';
        }

        if (target.matches('input, select, textarea')) {
            if ((target.type === 'radio' || target.type === 'checkbox')) {
                return target.checked ? target.value : '';
            }

            return target.value ?? '';
        }

        const checked = target.querySelector('input[type="radio"]:checked, input[type="checkbox"]:checked');
        if (checked) {
            return checked.value ?? '';
        }

        const input = target.querySelector('input, select, textarea');
        if (input) {
            return input.value ?? '';
        }

        return '';
    }

    function parseNumber(value) {
        if (value == null) {
            return 0;
        }

        const normalized = String(value)
            .replace(/\s/g, '')
            .replace(',', '.')
            .replace(/[^\d.\-]/g, '')
            .trim();

        const number = parseFloat(normalized);
        return Number.isFinite(number) ? number : 0;
    }

    function roundCurrency(value) {
        return Math.round((Number(value) || 0) * 100) / 100;
    }

    /* =========================================================
     * TOTAL FORM REPORT
     * ========================================================= */

    function totalForReport() {
        let total = 0;
        let totalKm = 0;

        const kmTotalInput = qs('form .km');
        const amountTotalInput = qs('form .total');

        const linesKm = qsa('form .report_lines_km_total');
        const linesAmount = qsa('form .report_lines_amount');

        linesKm.forEach((field) => {
            totalKm += parseInt(field.value || '0', 10);
        });

        linesAmount.forEach((field) => {
            total += roundCurrency(parseNumber(field.value));
        });

        total = parseFloat(roundCurrency(total)).toFixed(2);

        if (kmTotalInput) {
            kmTotalInput.value = String(totalKm);
        }

        if (amountTotalInput) {
            amountTotalInput.value = total;
        }

        const tripsCountEl = qs('.js-report-stat-lines');
        if (tripsCountEl) {
            tripsCountEl.textContent = String(linesKm.length);
        }

        const kmTotalEl = qs('.js-report-stat-km');
        if (kmTotalEl) {
            kmTotalEl.textContent = String(totalKm);
        }

        const amountTotalEl = qs('.js-report-stat-total');
        if (amountTotalEl) {
            amountTotalEl.textContent = total;
        }
    }

    /* =========================================================
     * TOOLTIPS
     * ========================================================= */

    function initTooltips(root = document) {
        /*
         * Pas de tooltip sur les écrans tactiles (pas de survol) : le tap émule un
         * mouseenter dont l'affichage est différé (setTimeout dans Bootstrap), il
         * survient donc après le hide() du clic et le tooltip reste affiché.
         * EasyAdmin initialise aussi les tooltips au chargement : on les supprime.
         */
        if (!window.matchMedia('(hover: hover)').matches) {
            qsa('[data-bs-toggle="tooltip"]', root).forEach((el) => {
                bootstrap.Tooltip.getInstance(el)?.dispose();
            });
            return;
        }

        qsa('[data-bs-toggle="tooltip"]', root).forEach((el) => {
            if (el.dataset.tooltipInitialized === '1') {
                return;
            }

            el.dataset.tooltipInitialized = '1';
            new bootstrap.Tooltip(el);
        });
    }

    /* =========================================================
     * INIT UI
     * ========================================================= */

    function hideAndPresetDateFields() {
        const month = qs('#Report_Year_month');
        const day = qs('#Report_Year_day');

        if (month) {
            month.style.display = 'none';
            month.value = '1';
        }

        if (day) {
            day.style.display = 'none';
            day.value = '1';
        }

        qsa('.report_start_date').forEach((el) => {
            const wrapper = el.parentElement?.parentElement?.parentElement;
            if (wrapper) {
                wrapper.style.display = 'none';
            }
        });

        qsa('.report_end_date').forEach((el) => {
            const wrapper = el.parentElement?.parentElement?.parentElement;
            if (wrapper) {
                wrapper.style.display = 'none';
            }
        });
    }

    function hideFavoritesField() {
        qsa('.report_favories').forEach((el) => {
            const wrapper = el.parentElement?.parentElement?.parentElement;
            if (wrapper) {
                wrapper.style.display = 'none';
            }
        });
    }

    /* =========================================================
     * DELAY
     * ========================================================= */

    const delay = (() => {
        let timer = 0;

        return (callback, ms) => {
            clearTimeout(timer);
            timer = setTimeout(callback, ms);
        };
    })();

    /* =========================================================
     * MODAL
     * ========================================================= */

    function doModal(heading, content, height = null, options = {}) {
        const existing = document.getElementById('dynamicModal');

        if (existing) {
            const existingInstance = bootstrap.Modal.getInstance(existing);
            existingInstance?.dispose();
            existing.remove();
        }

        const {
            size = 'lg',
            scrollable = false,
            centered = false,
            bodyClass = '',
            focus = true
        } = options;

        const dialogClasses = ['modal-dialog', `modal-${size}`];

        if (scrollable) {
            dialogClasses.push('modal-dialog-scrollable');
        }

        if (centered) {
            dialogClasses.push('modal-dialog-centered');
        }

        const bodyStyle = height ? `style="${height}"` : '';

        const html = `
            <div id="dynamicModal" class="modal fade" tabindex="-1" aria-labelledby="title-modal" aria-hidden="true">
                <div class="${dialogClasses.join(' ')}">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="title-modal">${heading}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body ${bodyClass}" ${bodyStyle}>
                            ${content}
                        </div>
                    </div>
                </div>
            </div>
        `;

        document.body.insertAdjacentHTML('beforeend', html);

        const modalEl = document.getElementById('dynamicModal');
        const modal = new bootstrap.Modal(modalEl, {
            backdrop: true,
            keyboard: true,
            focus: focus
        });

        modalEl.addEventListener('hidden.bs.modal', () => {
            modal.dispose();
            modalEl.remove();
        }, { once: true });

        modal.show();

        return modal;
    }

    /* =========================================================
     * GOOGLE MAPS
     * ========================================================= */

    function initAutocomplete(root = document) {
        if (!window.google || !google.maps || !google.maps.places) {
            return;
        }

        qsa('.autocomplete', root).forEach((input) => {
            if (input.dataset.autocompleteInitialized === '1') {
                return;
            }

            input.dataset.autocompleteInitialized = '1';

            new google.maps.places.Autocomplete(input, {
                componentRestrictions: { country: 'fr' }
            });
        });
    }

    function waitForGoogleMaps(callback, tries = 0) {

        if (window.google && google.maps) {

            callback();
            return;
        }

        if (tries > 40) {
            console.warn('Google Maps API non disponible');
            return;
        }

        setTimeout(() => {
            waitForGoogleMaps(callback, tries + 1);
        }, 250);
    }

    /* =========================================================
     * FETCH HELPERS
     * ========================================================= */

    async function fetchText(url, options = {}) {
        const response = await fetch(url, {
            credentials: 'same-origin',
            ...options
        });

        if (!response.ok) {
            throw response;
        }

        return response.text();
    }

    async function fetchJSON(url, options = {}) {
        const response = await fetch(url, {
            credentials: 'same-origin',
            ...options
        });

        if (!response.ok) {
            throw response;
        }

        return response.json();
    }

    function toFormUrlEncoded(data) {
        return new URLSearchParams(data).toString();
    }

    /* =========================================================
     * READONLY REPORT
     * ========================================================= */

    function getReadonlyContainer() {
        return document.getElementById('report-lines-readonly');
    }

    function getReadonlyTripItems() {
        const container = getReadonlyContainer();
        if (!container) return [];
        return Array.from(container.querySelectorAll('.tm-trip-item[data-trip-item]'));
    }

    function getReadonlySelectedTrips() {
        return qsa('[data-trip-select]:checked', getReadonlyContainer());
    }

    function updateReadonlyBatchSelection() {
        const container = getReadonlyContainer();
        if (!container) return;

        const allCheckboxes = qsa('[data-trip-select]', container);

        const visibleCheckboxes = allCheckboxes.filter(checkbox => {
            const item = checkbox.closest('.tm-trip-item[data-trip-item]');
            return item && !item.classList.contains('d-none');
        });

        const selectedCount = allCheckboxes.filter(cb => cb.checked).length;
        const visibleSelectedCount = visibleCheckboxes.filter(cb => cb.checked).length;

        const selectAll = container.querySelector('[data-trip-select-all]');
        const deleteBtn = container.querySelector('[data-trip-batch-delete]');
        const counter = container.querySelector('[data-trip-selected-count]');

        if (selectAll) {
            selectAll.checked =
                visibleCheckboxes.length > 0 &&
                visibleSelectedCount === visibleCheckboxes.length;

            selectAll.indeterminate =
                visibleSelectedCount > 0 &&
                visibleSelectedCount < visibleCheckboxes.length;

            selectAll.disabled = visibleCheckboxes.length === 0;
        }

        if (deleteBtn) {
            deleteBtn.classList.toggle('d-none', selectedCount === 0);
        }

        if (counter) {
            counter.textContent = selectedCount;
        }
    }

    function getReadonlySearchInput() {
        return getReadonlyContainer()?.querySelector('.tm-trip-search-input') || null;
    }

    function getReadonlySearchResetButton() {
        return getReadonlyContainer()?.querySelector('.tm-trip-search-reset') || null;
    }

    function getReadonlyEmptyState() {
        return getReadonlyContainer()?.querySelector('.tm-trip-empty') || null;
    }

    function getReadonlyPanelElements() {
        const panelEl = document.getElementById('ea-sidepanel');
        const backdropEl = document.getElementById('ea-sidepanel-backdrop');

        if (!panelEl) {
            return { panelEl: null, backdropEl: null, iframe: null, closeBtn: null };
        }

        return {
            panelEl,
            backdropEl,
            iframe: panelEl.querySelector('[data-sidepanel-iframe]'),
            closeBtn: panelEl.querySelector('[data-close-sidepanel]')
        };
    }

    function updateReadonlyStats() {
        const allItems = getReadonlyTripItems();

        let totalKm = 0;

        allItems.forEach((item) => {
            totalKm += parseNumber(
                item.dataset.km ?? 0
            );
        });

        const linesEl = document.querySelector(
            '.js-report-stat-lines'
        );

        const kmEl = document.querySelector(
            '.js-report-stat-km'
        );

        if (linesEl) {
            linesEl.textContent = String(allItems.length);
        }

        if (kmEl) {
            kmEl.textContent = String(Math.round(totalKm));
        }

        /*
        * On ne touche pas à .js-report-stat-total.
        * Le montant affiché vient du serveur et inclut :
        * - kilomètres × taux
        * - montant fixe annuel / 12
        * - majoration électrique éventuelle
        */
    }

    function applyReadonlySearchFilter() {
        const query = (getReadonlySearchInput()?.value || '').trim().toLowerCase();
        const resetBtn = getReadonlySearchResetButton();
        const emptyState = getReadonlyEmptyState();

        let visibleCount = 0;

        getReadonlyTripItems().forEach((item) => {
            const haystack = (item.dataset.search || '').toLowerCase();
            const matches = !query || haystack.includes(query);

            item.classList.toggle('d-none', !matches);

            if (matches) {
                visibleCount++;
            }
        });

        if (resetBtn) {
            resetBtn.classList.toggle('d-none', !query);
        }

        if (emptyState) {
            emptyState.classList.toggle('d-none', visibleCount > 0 || !query);
        }

        updateReadonlyBatchSelection();
    }

    function openReadonlySidepanel(url) {
        const { panelEl, backdropEl, iframe } = getReadonlyPanelElements();
        if (!panelEl || !iframe || !url) return;

        /* fermeture des tooltip */
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => {
            bootstrap.Tooltip.getInstance(el)?.hide();
        });

        iframe.dataset.firstLoadDone = '0';
        iframe.src = url;
        panelEl.classList.add('is-open');
        backdropEl?.classList.add('is-open');
        document.body.classList.add('tm-sidepanel-open');
        panelEl.setAttribute('aria-hidden', 'false');
    }

    function closeReadonlySidepanel() {
        const { panelEl, backdropEl, iframe } = getReadonlyPanelElements();
        if (!panelEl) return;

        panelEl.classList.remove('is-open');
        backdropEl?.classList.remove('is-open');
        document.body.classList.remove('tm-sidepanel-open');
        panelEl.setAttribute('aria-hidden', 'true');

        setTimeout(() => {
            if (iframe) {
                iframe.src = '';
            }
        }, 250);
    }

    async function refreshReportReadonly() {
        const container = getReadonlyContainer();
        const refreshUrl = container?.dataset.refreshUrl;

        if (!container || !refreshUrl) return false;

        const currentQuery = getReadonlySearchInput()?.value || '';

        // IDs des trajets avant le rafraîchissement
        const previousIds = new Set(
            getReadonlyTripItems().map(item => item.dataset.lineId)
        );

        try {
            setReadonlyStatsLoading(true);

            await new Promise((resolve) => requestAnimationFrame(resolve));
            await new Promise((resolve) => setTimeout(resolve, 80));

            const response = await fetch(refreshUrl, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            if (!response.ok) {
                throw new Error('Impossible de rafraîchir le contenu');
            }

            const html = await response.text();
            container.innerHTML = html;
            document.dispatchEvent(new Event('assistant:form-updated'));

            const newSearchInput = getReadonlySearchInput();
            if (newSearchInput) {
                newSearchInput.value = currentQuery;
            }

            applyReadonlySearchFilter();
            updateReadonlyStats();

            // Rechercher un trajet qui n'existait pas avant le rafraîchissement
            const newTrip = getReadonlyTripItems().find(item =>
                !previousIds.has(item.dataset.lineId)
            );

            if (newTrip) {

                // Si une recherche masque le nouveau trajet, on efface le filtre
                if (newTrip.classList.contains('d-none')) {
                    const searchInput = getReadonlySearchInput();

                    if (searchInput) {
                        searchInput.value = '';
                        applyReadonlySearchFilter();
                    }
                }

                const scrollContainer = container.querySelector('.tm-trip-list-dropdown');

                if (scrollContainer) {
                    requestAnimationFrame(() => {

                        const isScrollable =
                            scrollContainer.scrollHeight > scrollContainer.clientHeight + 1;

                        if (isScrollable) {

                            // 1. Positionner la liste dans la fenêtre
                            const listRect = scrollContainer.getBoundingClientRect();

                            const desiredTop = 120;

                            const pageOffset = listRect.top - desiredTop;

                            window.scrollBy({
                                top: pageOffset,
                                behavior: 'instant'
                            });

                            // 2. Centrer le trajet dans la scrollbar intérieure
                            const tripRect = newTrip.getBoundingClientRect();
                            const containerRect = scrollContainer.getBoundingClientRect();

                            const targetTop =
                                scrollContainer.scrollTop +
                                tripRect.top -
                                containerRect.top -
                                (scrollContainer.clientHeight - tripRect.height) / 2;

                            scrollContainer.scrollTo({
                                top: targetTop,
                                behavior: 'smooth'
                            });

                        } else {

                            // Sur mobile, la liste n'a pas de scrollbar interne
                            newTrip.scrollIntoView({
                                behavior: 'smooth',
                                block: 'center'
                            });
                        }

                        // Animation existante
                        newTrip.classList.add('tm-trip-item--highlight');

                        setTimeout(() => {
                            newTrip.classList.remove('tm-trip-item--highlight');
                        }, 3000);
                    });
                }
            }

            initTooltips(container);
            waitForGoogleMaps(() => {
                initAutocomplete(container);
            });

            setReadonlyStatsLoading(false);
            return true;
        } catch (error) {
            console.error(error);
            setReadonlyStatsLoading(false);
            return false;
        }
    }

    async function refreshReadonlyOrReload() {
        const refreshed = await refreshReportReadonly();

        if (!refreshed) {
            window.location.reload();
        }
    }

    function bindReadonlyContainerEvents() {
        document.addEventListener('click', async function (e) {
            const container = getReadonlyContainer();
            if (!container) return;

            const clickedInsideContainer = e.target.closest('#report-lines-readonly');
            if (!clickedInsideContainer) return;

            const openBtn = e.target.closest('[data-open-sidepanel], [data-edit]');
            if (openBtn) {
                e.preventDefault();
                e.stopPropagation();
                openReadonlySidepanel(openBtn.dataset.url);
                return;
            }

            const resetBtn = e.target.closest('.tm-trip-search-reset');
            if (resetBtn) {
                e.preventDefault();

                const input = getReadonlySearchInput();
                if (input) {
                    input.value = '';
                    input.focus();
                }

                applyReadonlySearchFilter();
                return;
            }

            const batchDeleteBtn = e.target.closest('[data-trip-batch-delete]');

            if (batchDeleteBtn) {
                e.preventDefault();
                e.stopPropagation();

                if (batchDeleteBtn.disabled) return;

                const selected = getReadonlySelectedTrips();
                const ids = selected.map(cb => cb.value);

                if (!ids.length) return;

                if (!confirm(
                    `Confirmer la suppression de ${ids.length} trajet(s) ?`
                )) {
                    return;
                }

                const body = new URLSearchParams({
                    _token: batchDeleteBtn.dataset.token
                });

                ids.forEach(id => body.append('ids[]', id));

                batchDeleteBtn.disabled = true;

                try {
                    const response = await fetch(batchDeleteBtn.dataset.url, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Content-Type': 'application/x-www-form-urlencoded'
                        },
                        body
                    });

                    if (!response.ok) {
                        const text = await response.text();
                        throw new Error(text || 'Suppression impossible');
                    }

                    await refreshReadonlyOrReload();

                } catch (error) {
                    console.error(error);
                    alert('Erreur lors de la suppression multiple');
                } finally {
                    if (batchDeleteBtn.isConnected) {
                        batchDeleteBtn.disabled = false;
                    }
                }

                return;
            }

            const deleteBtn = e.target.closest('[data-delete]');
            if (deleteBtn) {
                e.preventDefault();
                e.stopPropagation();

                if (!confirm('Confirmer la suppression ?')) {
                    return;
                }

                deleteBtn.disabled = true;

                try {
                    const response = await fetch(deleteBtn.dataset.url, {
                        method: 'POST',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Content-Type': 'application/x-www-form-urlencoded'
                        },
                        body: new URLSearchParams({
                            _token: deleteBtn.dataset.token
                        })
                    });

                    if (!response.ok) {
                        const text = await response.text();
                        alert('Suppression impossible : ' + text);
                        deleteBtn.disabled = false;
                        return;
                    }

                    await refreshReadonlyOrReload();
                } catch (error) {
                    alert('Erreur réseau lors de la suppression');
                    deleteBtn.disabled = false;
                }

                return;
            }
        });

        document.addEventListener('input', function (e) {
            if (!e.target.closest('#report-lines-readonly .tm-trip-search-input')) {
                return;
            }

            applyReadonlySearchFilter();
        });

        document.addEventListener('change', function (e) {

            const container = getReadonlyContainer();
            if (!container || !container.contains(e.target)) return;

            if (e.target.matches('[data-trip-select-all]')) {

                const checked = e.target.checked;

                getReadonlyTripItems().forEach(item => {
                    if (item.classList.contains('d-none')) return;

                    const checkbox = item.querySelector('[data-trip-select]');

                    if (checkbox) {
                        checkbox.checked = checked;
                    }
                });

                updateReadonlyBatchSelection();
                return;
            }

            if (e.target.matches('[data-trip-select]')) {
                updateReadonlyBatchSelection();
            }
        });
    }

    function bindReadonlyPanelEvents() {
        const { backdropEl, panelEl, closeBtn } = getReadonlyPanelElements();

        backdropEl?.addEventListener('click', function () {
            closeReadonlySidepanel();
        });

        closeBtn?.addEventListener('click', function () {
            closeReadonlySidepanel();
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && panelEl?.classList.contains('is-open')) {
                closeReadonlySidepanel();
            }
        });
    }

    function bindReadonlyWindowMessageEvents() {
        window.addEventListener('message', async function (event) {
            const data = event.data || {};

            if (data.type === 'report-line-preview') {
                const { kmEl } = getReadonlyStatElements();

                if (kmEl) kmEl.classList.add('is-loading');

                requestAnimationFrame(() => {
                    if (kmEl && data.km !== undefined) {
                        kmEl.textContent = data.km;
                    }

                    if (kmEl) kmEl.classList.remove('is-loading');
                });

                return;
            }

            if (data.type === 'ea-modal-action' && data.action === 'save') {
                setReadonlyStatsLoading(true);

                await new Promise((resolve) => requestAnimationFrame(resolve));
                await new Promise((resolve) => setTimeout(resolve, 80));

                closeReadonlySidepanel();
                await refreshReadonlyOrReload();
            }
        });
    }

    function bindReadonlyIframeRedirectFallback() {
        const { iframe } = getReadonlyPanelElements();

        if (!iframe || iframe.dataset.redirectFallbackBound === '1') {
            return;
        }

        iframe.dataset.redirectFallbackBound = '1';

        iframe.addEventListener('load', async function () {
            const { panelEl } = getReadonlyPanelElements();

            if (!panelEl?.classList.contains('is-open')) {
                return;
            }

            /*
            * Premier chargement normal du formulaire dans l'iframe :
            * on ne ferme pas.
            */
            if (iframe.dataset.firstLoadDone !== '1') {
                iframe.dataset.firstLoadDone = '1';
                return;
            }

            let doc = null;

            try {
                doc = iframe.contentDocument || iframe.contentWindow?.document;
            } catch (e) {
                return;
            }

            if (!doc) {
                return;
            }

            /*
            * Si après sauvegarde l'iframe contient la page rapport/liste,
            * c'est qu'EasyAdmin a redirigé dans l'iframe au lieu de notifier le parent.
            */
            const hasReportReadonlyList = !!doc.querySelector('#report-lines-readonly');
            const hasSidebarForm = !!doc.querySelector('form');

            if (!hasReportReadonlyList && hasSidebarForm) {
                return;
            }

            setReadonlyStatsLoading(true);

            closeReadonlySidepanel();
            await refreshReadonlyOrReload();
        });
    }

    function getReadonlyStatElements() {
        return {
            linesEl: document.querySelector('.js-report-stat-lines'),
            kmEl: document.querySelector('.js-report-stat-km'),
            totalEl: document.querySelector('.js-report-stat-total')
        };
    }

    function setReadonlyStatsLoading(loading) {
        const { linesEl, kmEl, totalEl } = getReadonlyStatElements();

        [linesEl, kmEl, totalEl].forEach((el) => {
            if (!el) return;
            el.classList.toggle('is-loading', loading);
        });
    }

    /* =========================================================
     * DISTANCE
     * ========================================================= */

    function calculDistance(line, distance, dpt, arv) {
        if (!distance || !dpt || !arv) {
            return;
        }

        if (dpt.value && arv.value) {
            const service = new google.maps.DistanceMatrixService();

            qsa('form .report_km_total').forEach((el) => {
                el.value = '';
                addLoading(el);
            });

            qsa('form .report_amount').forEach((el) => {
                el.value = '';
                addLoading(el);
            });

            if (line) {
                const kmTotal = line.querySelector('.report_lines_km_total');
                const amount = line.querySelector('.report_lines_amount');

                if (kmTotal) {
                    kmTotal.value = '';
                    addLoading(kmTotal);
                }

                if (amount) {
                    amount.value = '';
                    addLoading(amount);
                }
            }

            service.getDistanceMatrix(
                {
                    origins: [dpt.value],
                    destinations: [arv.value],
                    travelMode: google.maps.TravelMode.DRIVING,
                    unitSystem: google.maps.UnitSystem.METRIC,
                    avoidHighways: false,
                    avoidTolls: false
                },
                (response, status) => {
                    if (status !== google.maps.DistanceMatrixStatus.OK) {
                        alert('Error was: ' + status);
                        return;
                    }

                    for (let i = 0; i < response.originAddresses.length; i++) {
                        if (typeof response.rows[i] === 'undefined') {
                            continue;
                        }

                        const results = response.rows[i].elements;

                        for (let j = 0; j < results.length; j++) {
                            const element = results[j];

                            if (!element || typeof element.distance === 'undefined') {
                                continue;
                            }

                            const km = Math.round(element.distance.value / 1000);

                            if (distance.value !== String(km)) {
                                setFieldValue(distance, km);
                            }
                        }
                    }
                }
            );
        }

        delay(() => {
            calculTotalLineKm(line);
        }, 800);
    }

    function calculTotalLineKm(line) {
        let totalKm = 0;

        if (line == null) {
            const km = parseFloat(qs('form .report_km')?.value || '0');
            const isReturn = qs('form .report_is_return')?.checked;

            totalKm = isReturn ? km * 2 : km;

            const totalField = qs('form .report_km_total');
            removeLoading(totalField);

            if (totalField) {
                totalField.value = Math.round(totalKm);
            }
        } else {
            const km = parseFloat(line.querySelector('.report_lines_km')?.value || '0');
            const isReturn = line.querySelector('.report_lines_is_return')?.checked;

            totalKm = isReturn ? km * 2 : km;

            const totalField = line.querySelector('.report_lines_km_total');
            removeLoading(totalField);

            if (totalField) {
                totalField.value = Math.round(totalKm);
            }
        }

        requestForGeneratingAmount(line);
    }

    /* =========================================================
     * AMOUNT
     * ========================================================= */

    async function requestForGeneratingAmount(line = null) {
        const params = new URLSearchParams(window.location.search);

        let totalField;
        let kmField;
        let vehiculeField;
        let reportId = null;
        let reportLineId = null;

        if (line) {
            totalField = line.querySelector('.report_lines_amount');
            kmField = line.querySelector('.report_lines_km_total');
            vehiculeField = line.querySelector('.report_lines_vehicule');
            reportId = params.get('entityId');
        } else {
            totalField = document.querySelector('.report_amount');
            kmField = document.querySelector('form .report_km_total');
            vehiculeField = document.querySelector('.report_vehicule');
            reportLineId = params.get('entityId');
        }

        const kmValue = kmField ? kmField.value : '';
        const vehiculeValue = getFieldValue(vehiculeField);

        if (kmValue !== '' && vehiculeField) {
            const requestUrl = new URL(url_generateAmountAction, window.location.origin);

            if (reportId) {
                requestUrl.searchParams.set('report_id', reportId);
            }

            if (reportLineId) {
                requestUrl.searchParams.set('report_line_id', reportLineId);
            }

            requestUrl.searchParams.set('distance', kmValue);
            requestUrl.searchParams.set('vehicule', vehiculeValue);

            try {
                if (totalField) {
                    totalField.value = '';
                    totalField.classList.add('loading');
                }

                const response = await fetch(requestUrl.toString(), {
                    method: 'GET',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    credentials: 'same-origin'
                });

                if (!response.ok) {
                    throw new Error('Erreur lors du calcul du montant');
                }

                const data = await response.json();

                if (totalField) {
                    totalField.classList.remove('loading');

                    if (data.amount !== null && data.amount !== undefined) {
                        totalField.value = parseFloat(data.amount).toFixed(2);
                    }
                }

                if (line) {
                    totalForReport();
                }
            } catch (error) {
                console.error(error);

                if (totalField) {
                    totalField.classList.remove('loading');
                }
            }

            return false;
        }
    }

    /* =========================================================
     * DEPENDENT FIELDS
     * ========================================================= */

    async function requestDependentChange(obj, classToChange, action) {
        const data = {};
        data[obj.name] = obj.value;
        data['Vehicule[type]'] = qs('.vehicule_type:checked')?.value || '';

        qsa(classToChange).forEach((el) => {
            if (el.tomselect) {
                el.tomselect.clear(true);
            } else {
                el.value = '';
            }

            addLoading(el);
        });

        try {
            const html = await fetchText(action, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: toFormUrlEncoded(data)
            });

            replaceFieldParentFromHtml(classToChange, html);
        } catch (error) {
            try {
                const html = await error.text();
                if (html) {
                    replaceFieldParentFromHtml(classToChange, html);
                }
            } catch (fallbackError) {
                console.error(fallbackError);
            }
        }
    }

    function replaceFieldParentFromHtml(classToChange, html) {
        const doc = parseHTML(html);
        const newField = doc.querySelector(classToChange);
        const currentField = document.querySelector(classToChange);

        if (!newField || !currentField) {
            return;
        }

        // Détruire l'ancienne instance TomSelect
        if (currentField.tomselect) {
            currentField.tomselect.destroy();
        }

        if (!newField.parentElement || !currentField.parentElement) {
            return;
        }

        // Remplacer le champ et son conteneur
        currentField.parentElement.replaceWith(newField.parentElement);

        // Initialiser TomSelect sur le nouveau champ
        initVehiculeTomSelect(newField);

        // Conserver les fonctionnalités existantes
        initTooltips(document);

        waitForGoogleMaps(() => {
            initAutocomplete(document);
        });
    }

    /* =========================================================
     * DATES
     * ========================================================= */

    function dateTypeRange() {
        const travelDates = qsa('form .report_lines_travel_date');
        const startDate = qs('form .report_start_date');
        const endDate = qs('form .report_end_date');

        travelDates.forEach((el) => {
            if (startDate) {
                el.setAttribute('min', startDate.value);
            }
            if (endDate) {
                el.setAttribute('max', endDate.value);
            }
        });
    }

    /* =========================================================
     * FAVORITES
     * ========================================================= */

    function buildFavoriteModalContent(innerHtml) {
        return `
            <div class="favorite-modal">
                <div class="favorite-modal__toolbar mb-3">
                    <div class="input-group">
                        <span class="input-group-text">
                            <i class="fa-solid fa-magnifying-glass"></i>
                        </span>
                        <input
                            type="search"
                            class="form-control favorite-modal-search"
                            placeholder="Rechercher une adresse favorite"
                            autocomplete="off"
                        >
                        <button type="button" class="btn btn-outline-secondary favorite-modal-search-reset d-none">
                            Réinitialiser
                        </button>
                    </div>
                    <div class="form-text mt-2 favorite-modal-count"></div>
                </div>

                <div class="favorite-modal-empty alert alert-light border d-none mb-0">
                    Aucune adresse ne correspond à votre recherche.
                </div>

                <div class="favorite-modal-list">
                    ${innerHtml}
                </div>
            </div>
        `;
    }

    function getFavoriteChoiceRows(modalEl) {
        return qsa('.favorite-modal-list .form-check', modalEl);
    }

    function getFavoriteSearchInput(modalEl) {
        return qs('.favorite-modal-search', modalEl);
    }

    function getFavoriteSearchReset(modalEl) {
        return qs('.favorite-modal-search-reset', modalEl);
    }

    function getFavoriteEmptyState(modalEl) {
        return qs('.favorite-modal-empty', modalEl);
    }

    function getFavoriteCountEl(modalEl) {
        return qs('.favorite-modal-count', modalEl);
    }

    function getFavoriteChoiceLabelText(row) {
        const label = row.querySelector('.form-check-label');
        const input = row.querySelector('.report_favories_choice');

        const labelText = label?.textContent?.trim() || '';
        const inputValue = input?.value?.trim() || '';

        return `${labelText} ${inputValue}`.trim().toLowerCase();
    }

    function applyFavoriteSearchFilter(modalEl) {
        const input = getFavoriteSearchInput(modalEl);
        const resetBtn = getFavoriteSearchReset(modalEl);
        const emptyState = getFavoriteEmptyState(modalEl);
        const countEl = getFavoriteCountEl(modalEl);
        const rows = getFavoriteChoiceRows(modalEl);

        const query = (input?.value || '').trim().toLowerCase();

        let visibleCount = 0;
        let totalCount = 0;

        rows.forEach((row) => {
            const choice = row.querySelector('.report_favories_choice');

            if (!choice || choice.disabled || !choice.value) {
                row.classList.add('d-none');
                return;
            }

            totalCount++;
            const haystack = getFavoriteChoiceLabelText(row);
            const matches = !query || haystack.includes(query);

            row.classList.toggle('d-none', !matches);

            if (matches) {
                visibleCount++;
            }
        });

        if (resetBtn) {
            resetBtn.classList.toggle('d-none', !query);
        }

        if (emptyState) {
            emptyState.classList.toggle('d-none', visibleCount > 0 || !query);
        }

        if (countEl) {
            if (!totalCount) {
                countEl.textContent = 'Aucune adresse favorite disponible.';
            } else if (!query) {
                countEl.textContent = `${totalCount} adresse${totalCount > 1 ? 's' : ''} disponible${totalCount > 1 ? 's' : ''}.`;
            } else {
                countEl.textContent = `${visibleCount} résultat${visibleCount > 1 ? 's' : ''} sur ${totalCount}.`;
            }
        }
    }

    function focusFavoriteSearch(modalEl) {
        const input = getFavoriteSearchInput(modalEl);
        if (!input) return;

        requestAnimationFrame(() => {
            input.focus();
            input.select();
        });
    }

    function resolveFavoriteContext(field, fallbackLine = null) {
        const form = field?.closest('form') || null;
        const line = fallbackLine || getLineContainer(field);

        if (line) {
            return {
                line,
                distance: line.querySelector('.report_lines_km'),
                dpt: line.querySelector('.report_lines_start'),
                arv: line.querySelector('.report_lines_end')
            };
        }

        return {
            line: null,
            distance: form?.querySelector('.report_km') || null,
            dpt: form?.querySelector('.lines_start') || null,
            arv: form?.querySelector('.lines_end') || null
        };
    }

    function setFavoriteValue(field, value) {
        if (!field) {
            return;
        }

        field.value = value;
        field.setAttribute('value', value);

    }

    function formatFavoriteChoices(modalEl) {
        const rows = getFavoriteChoiceRows(modalEl);

        rows.forEach((row) => {
            const input = row.querySelector('.report_favories_choice');
            const label = row.querySelector('.form-check-label');

            if (!input || !label) {
                return;
            }

            const address = (input.value || '').trim();
            if (!address) {
                row.classList.add('d-none');
                return;
            }

            let name = (label.textContent || '').trim();

            if (name.includes(address)) {
                name = name.replace(address, '').trim();
            }

            name = name.replace(/[:\-–—\s]+$/, '').trim();

            if (!name) {
                name = 'Adresse favorite';
            }

            label.textContent = '';

            const line = document.createElement('span');
            line.className = 'favorite-choice-line';

            const strong = document.createElement('strong');
            strong.className = 'favorite-choice-name';
            strong.textContent = name;

            const separator = document.createElement('span');
            separator.className = 'favorite-choice-separator';
            separator.textContent = ' — ';

            const addressSpan = document.createElement('span');
            addressSpan.className = 'favorite-choice-address';
            addressSpan.textContent = address;

            line.appendChild(strong);
            line.appendChild(separator);
            line.appendChild(addressSpan);

            label.appendChild(line);
        });
    }

    function getFavoriteMotifField(field, fallbackLine = null) {
        const line = fallbackLine || getLineContainer(field);

        if (line) {
            return line.querySelector('.report_lines_comment');
        }

        return field?.closest('form')?.querySelector('.report_lines_comment') || null;
    }

    let favoriteModalOpening = false;
    let favoriteModalLastTriggerAt = 0;

    async function favoriteModal(btn, urlAjax, fieldToChange, fallbackLine = null) {
        const now = Date.now();

        if (favoriteModalOpening || (now - favoriteModalLastTriggerAt) < 250) {
            return;
        }

        favoriteModalLastTriggerAt = now;

        const existingModal = document.getElementById('dynamicModal');
        if (existingModal) {
            return;
        }

        if (!btn || btn.dataset.favoriteModalBusy === '1') {
            return;
        }

        favoriteModalOpening = true;
        btn.dataset.favoriteModalBusy = '1';

        try {
            btn.disabled = true;

            if (!btn.querySelector('.spinner-border')) {
                btn.insertAdjacentHTML(
                    'beforeend',
                    ' <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>'
                );
            }

            const html = await fetchText(urlAjax, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            const doc = parseHTML(html);
            const favoritesBlock = doc.querySelector('.report_favories');

            if (!favoritesBlock) {
                return;
            }

            const modalContent = buildFavoriteModalContent(favoritesBlock.innerHTML);

            doModal(
                'Sélectionnez une de vos adresses',
                modalContent,
                null,
                {
                    size: 'lg',
                    scrollable: true,
                    centered: true,
                    bodyClass: 'favorite-address-modal-body',
                    focus: false
                }
            );

            const modalEl = document.getElementById('dynamicModal');
            if (!modalEl) {
                return;
            }

            const modalInstance = bootstrap.Modal.getOrCreateInstance(modalEl);

            let valueApplied = false;

            formatFavoriteChoices(modalEl);
            applyFavoriteSearchFilter(modalEl);
            modalEl.addEventListener('shown.bs.modal', () => {
                focusFavoriteSearch(modalEl);
            }, { once: true });

            const applyFavorite = (choice) => {
                const value = choice?.value || '';

                if (valueApplied || !value || !fieldToChange) {
                    return;
                }

                valueApplied = true;

                setFavoriteValue(fieldToChange, value);

                // Remplit le motif uniquement si l'adresse choisie est l'arrivée.
                if (
                    fieldToChange.classList.contains('lines_end')
                    || fieldToChange.classList.contains('report_lines_end')
                ) {
                    const line = fallbackLine || getLineContainer(fieldToChange);

                    const motifField = line
                        ? line.querySelector('.report_lines_comment')
                        : fieldToChange
                            .closest('form')
                            ?.querySelector('.report_lines_comment, .report_comment');

                    const motifExistant = motifField?.value.trim() || '';
                    const motifAdresse = choice.dataset.motif?.trim() || '';

                    if (motifField && !motifExistant && motifAdresse) {
                        setFieldValue(motifField, motifAdresse);

                        motifField.dispatchEvent(
                            new Event('input', { bubbles: true })
                        );
                        motifField.dispatchEvent(
                            new Event('change', { bubbles: true })
                        );
                    }
                }

                const context = resolveFavoriteContext(fieldToChange, fallbackLine);

                modalEl.addEventListener('hidden.bs.modal', () => {
                    delay(() => {
                        calculDistance(
                            context.line,
                            context.distance,
                            context.dpt,
                            context.arv
                        );
                    }, 200);
                }, { once: true });

                modalInstance.hide();
            };

            modalEl.addEventListener('input', (e) => {
                if (e.target.closest('.favorite-modal-search')) {
                    applyFavoriteSearchFilter(modalEl);
                }
            });

            modalEl.addEventListener('click', (e) => {
                const resetBtn = e.target.closest('.favorite-modal-search-reset');
                if (resetBtn) {
                    e.preventDefault();
                    const input = getFavoriteSearchInput(modalEl);
                    if (input) {
                        input.value = '';
                        input.focus();
                    }
                    applyFavoriteSearchFilter(modalEl);
                    return;
                }

                const choice = e.target.closest('.report_favories_choice');
                if (choice) {
                    applyFavorite(choice);
                    return;
                }

                const label = e.target.closest('.form-check-label');
                if (label) {
                    const input = label.parentElement?.querySelector('.report_favories_choice');
                    if (input && !input.disabled && input.value) {
                        input.checked = true;
                        applyFavorite(input);
                    }
                }
            });

            modalEl.addEventListener('change', (e) => {
                const choice = e.target.closest('.report_favories_choice');
                if (choice && !choice.disabled && choice.value) {
                    applyFavorite(choice);
                }
            });

            modalEl.addEventListener('keydown', (e) => {
                if (e.key !== 'Enter') {
                    return;
                }

                const input = e.target.closest('.favorite-modal-search');
                if (!input) {
                    return;
                }

                e.preventDefault();

                const firstVisibleChoice = qsa('.favorite-modal-list .report_favories_choice', modalEl)
                    .find((choice) => !choice.closest('.form-check')?.classList.contains('d-none') && !!choice.value);

                if (firstVisibleChoice) {
                    firstVisibleChoice.checked = true;
                    applyFavorite(firstVisibleChoice);
                }
            });

            modalEl.addEventListener('hidden.bs.modal', () => {
                favoriteModalOpening = false;
                btn.dataset.favoriteModalBusy = '0';
            }, { once: true });

        } catch (error) {
            console.error('Erreur favoriteModal', error);
            favoriteModalOpening = false;
            btn.dataset.favoriteModalBusy = '0';
        } finally {
            btn.disabled = false;
            btn.querySelector('.spinner-border')?.remove();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Calendar IMPORT PIPELINE
    |--------------------------------------------------------------------------
    */

    async function processSingleCalendarLine(line) {

        const distanceField = line.querySelector('.report_lines_km');

        const kmTotalField = line.querySelector('.report_lines_km_total');

        const amountField = line.querySelector('.report_lines_amount');

        const startField = line.querySelector('.report_lines_start');

        const endField = line.querySelector('.report_lines_end');

        const isReturnField = line.querySelector('.report_lines_is_return');

        if (
            !distanceField
            || !kmTotalField
            || !amountField
            || !startField
            || !endField
        ) {
            return;
        }

        if (
            !startField.value
            || !endField.value
        ) {
            return;
        }

        addLoading(distanceField);
        addLoading(kmTotalField);
        addLoading(amountField);

        /*
        |--------------------------------------------------------------------------
        | 1. DISTANCE GOOGLE
        |--------------------------------------------------------------------------
        */

        const km = await calculateGoogleDistance(
            startField.value,
            endField.value
        );

        removeLoading(distanceField);

        distanceField.value = km;

        /*
        |--------------------------------------------------------------------------
        | 2. KM TOTAL
        |--------------------------------------------------------------------------
        */

        let kmTotal = km;

        if (isReturnField?.checked) {
            kmTotal = km * 2;
        }

        removeLoading(kmTotalField);

        kmTotalField.value = Math.round(kmTotal);

        /*
        |--------------------------------------------------------------------------
        | 3. AMOUNT
        |--------------------------------------------------------------------------
        */

        const amount = await calculateAmountForLine(
            line,
            kmTotal
        );

        removeLoading(amountField);

        amountField.value = parseFloat(amount || 0).toFixed(2);

        const lineId = line.dataset.lineId;

        if (lineId) {
            try {
                await fetch(
                    '/app/report-line/' + lineId + '/update-distance',
                    {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: JSON.stringify({
                            km: km,
                            kmTotal: kmTotal,
                            amount: amount
                        })
                    }
                );

            } catch (e) {
                console.error('SAVE ERROR', e);
            }
        }
    }

    async function processAssistantPreviewCalendarLines() {

        const lines = qsa('#preview-zone .tm-trip-item[data-calendar="1"]');

        if (!lines.length) {
            return;
        }

        const confirmBtn = document.querySelector('.js-confirm-dup');

        if (confirmBtn) {
            confirmBtn.disabled = true;
            confirmBtn.classList.add('opacity-50');
        }

        showAssistantPreviewLoader(`Calcul de ${lines.length} trajet(s)...`);

        for (let i = 0; i < lines.length; i++) {
            const line = lines[i];

            updateAssistantPreviewLoader(`Calcul du trajet ${i + 1} / ${lines.length}...`);

            await processSingleCalendarLine(line);

            const km = line.querySelector('.report_lines_km')?.value || 0;
            const kmTotal = line.querySelector('.report_lines_km_total')?.value || 0;
            const amount = line.querySelector('.report_lines_amount')?.value || '0.00';

            line.querySelector('.js-preview-km').textContent = km > 0 ? km : 'Non calculé';
            line.querySelector('.js-preview-km-total').textContent = kmTotal > 0 ? kmTotal : 'Non calculé';
            line.querySelector('.js-preview-amount').textContent =
                parseNumber(amount) > 0
                    ? parseFloat(amount).toFixed(2).replace('.', ',') + ' €'
                    : 'Non calculé';
        }

        refreshAssistantTripsJson();
        refreshAssistantCalculationWarnings();

        if (confirmBtn && !document.querySelector('#preview-zone .js-calculation-error')) {
            confirmBtn.disabled = false;
            confirmBtn.classList.remove('opacity-50');
        }

        updateAssistantPreviewLoader('Calcul terminé');

        setTimeout(() => {
            hideAssistantPreviewLoader();
        }, 800);
    }

    function showAssistantPreviewLoader(message = 'Calcul des trajets en cours...') {
        doModal(
            'Calcul des trajets',
            `
                <div id="assistant-preview-loader" class="text-center py-4">
                    <div class="spinner-border mb-3" role="status" aria-hidden="true"></div>
                    <div>
                        <strong class="js-assistant-preview-loader-message">${message}</strong>
                    </div>
                    <div class="form-text mt-2">
                        Merci de patienter, les distances et montants sont calculés automatiquement.
                    </div>
                </div>
            `,
            null,
            {
                size: 'md',
                scrollable: false,
                centered: true
            }
        );

        const modalEl = document.getElementById('dynamicModal');

        if (modalEl) {
            modalEl.querySelector('.btn-close')?.remove();
            modalEl.setAttribute('data-bs-backdrop', 'static');
            modalEl.setAttribute('data-bs-keyboard', 'false');
        }
    }

    function updateAssistantPreviewLoader(message) {
        const messageEl = document.querySelector(
            '.js-assistant-preview-loader-message'
        );

        if (messageEl) {
            messageEl.textContent = message;
        }
    }

    function hideAssistantPreviewLoader() {
        const modalEl = document.getElementById('dynamicModal');

        if (!modalEl) {
            return;
        }

        const modal = bootstrap.Modal.getInstance(modalEl);

        if (modal) {
            modal.hide();
        } else {
            modalEl.remove();
        }
    }

    function refreshAssistantTripsJson() {
        const trips = [];

        qsa('#preview-zone .tm-trip-item').forEach((line) => {
            trips.push({
                date: line.querySelector('.report_lines_travel_date')?.value || '',
                start: line.querySelector('.report_lines_start')?.value || '',
                end: line.querySelector('.report_lines_end')?.value || '',
                km: line.querySelector('.report_lines_km')?.value || 0,
                km_total: line.querySelector('.report_lines_km_total')?.value || 0,
                is_return: line.querySelector('.report_lines_is_return')?.checked || false,
                vehicule_id: line.querySelector('.report_lines_vehicule')?.value || '',
                amount: line.querySelector('.report_lines_amount')?.value || 0,
                comment: line.querySelector('.report_lines_comment')?.value || '',
            });
        });

        const input = document.getElementById('assistant-trips-json');

        if (input) {
            input.value = JSON.stringify(trips);
        }
    }

    function refreshAssistantCalculationWarnings() {
        const previewZone = document.getElementById('preview-zone');

        if (!previewZone) {
            return;
        }

        const rows = qsa('.tm-trip-item', previewZone);
        const warning = document.getElementById('calculation-warning');
        const confirmBtn = document.querySelector('.js-confirm-dup');

        let hasError = false;
        let selectableCount = 0;

        rows.forEach((line) => {
            const kmTotal = parseNumber(
                line.querySelector('.report_lines_km_total')?.value || 0
            );

            const amount = parseNumber(
                line.querySelector('.report_lines_amount')?.value || 0
            );

            const isCalculated = kmTotal > 0 && amount > 0;

            line.classList.toggle('table-warning', !isCalculated);
            line.classList.toggle('js-calculation-error', !isCalculated);
            line.dataset.calculationError = isCalculated ? '0' : '1';

            const checkbox = line.querySelector(
                '.js-calendar-trip-selection'
            );

            if (checkbox) {
                checkbox.disabled = !isCalculated;
                checkbox.classList.toggle('d-none', !isCalculated);

                if (!isCalculated) {
                    checkbox.checked = false;
                } else {
                    checkbox.title = '';
                    selectableCount++;
                }
            }

            const kmTotalCell = line.querySelector(
                '.js-preview-km-total'
            );

            const amountCell = line.querySelector(
                '.js-preview-amount'
            );

            if (!isCalculated) {
                hasError = true;

                if (kmTotalCell && kmTotal <= 0) {
                    kmTotalCell.innerHTML =
                        '<span class="text-warning fw-bold">Non calculé</span>';
                }

                if (amountCell && amount <= 0) {
                    amountCell.innerHTML =
                        '<span class="text-warning fw-bold">Non calculé</span>';
                }
            }
        });

        if (warning) {
            warning.classList.toggle('d-none', !hasError);
        }

        /*
        * On ne bloque plus le bouton parce qu'une ligne est orange.
        * On bloque seulement s'il n'existe aucune ligne sélectionnable.
        */
        if (confirmBtn && selectableCount === 0) {
            confirmBtn.disabled = true;
            confirmBtn.classList.add('opacity-50');
        }

        window.updateTripSelectionState?.();
    }

    /*
    |--------------------------------------------------------------------------
    | GOOGLE DISTANCE
    |--------------------------------------------------------------------------
    */

    async function calculateGoogleDistance(origin, destination) {

        return new Promise((resolve) => {
            if (
                !window.google
                || !google.maps
            ) {
                resolve(0);
                return;
            }

            const service =
                new google.maps.DistanceMatrixService();

            service.getDistanceMatrix(
                {
                    origins: [origin],
                    destinations: [destination],
                    travelMode: google.maps.TravelMode.DRIVING,
                    unitSystem: google.maps.UnitSystem.METRIC,
                    avoidHighways: false,
                    avoidTolls: false
                },
                (response, status) => {

                    if (
                        status !== google.maps.DistanceMatrixStatus.OK
                    ) {
                        console.error(status);

                        resolve(0);

                        return;
                    }

                    try {

                        const element =
                            response.rows?.[0]?.elements?.[0];

                        if (
                            !element
                            || !element.distance
                        ) {
                            resolve(0);
                            return;
                        }

                        const km = Math.round(
                            element.distance.value / 1000
                        );

                        resolve(km);

                    } catch (e) {

                        console.error(e);

                        resolve(0);
                    }
                }
            );
        });
    }

    /*
    |--------------------------------------------------------------------------
    | CALCULATE AMOUNT
    |--------------------------------------------------------------------------
    */

    async function calculateAmountForLine(line, distance) {

        return new Promise(async (resolve) => {

            try {

                const params =
                    new URLSearchParams(window.location.search);

                const reportId =
                    params.get('entityId');

                const vehiculeValue =
                    line.dataset.vehicule;

                if (
                    !distance
                    || !vehiculeValue
                ) {
                    resolve(0);
                    return;
                }

                const requestUrl =
                    new URL(
                        url_generateAmountAction,
                        window.location.origin
                    );

                requestUrl.searchParams.set(
                    'report_id',
                    reportId
                );

                requestUrl.searchParams.set(
                    'distance',
                    distance
                );

                requestUrl.searchParams.set(
                    'vehicule',
                    vehiculeValue
                );

                const response = await fetch(
                    requestUrl.toString(),
                    {
                        method: 'GET',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        credentials: 'same-origin'
                    }
                );

                if (!response.ok) {

                    resolve(0);

                    return;
                }

                const data = await response.json();

                resolve(data.amount || 0);

            } catch (e) {

                console.error(e);

                resolve(0);
            }
        });
    }


})();