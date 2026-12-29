(() => {
    const formLoadingOverlay = document.createElement('div');
    formLoadingOverlay.className = 'form-loading-overlay';
    formLoadingOverlay.hidden = true;
    formLoadingOverlay.setAttribute('role', 'status');
    formLoadingOverlay.setAttribute('aria-live', 'polite');
    const loadingMessage = document.createElement('span');
    loadingMessage.textContent = window.salonTranslate ? window.salonTranslate('savingChanges') : 'Saving your changes…';
    formLoadingOverlay.innerHTML = '<div><span class="spinner" aria-hidden="true"></span></div>';
    formLoadingOverlay.firstElementChild.append(loadingMessage);
    document.body.append(formLoadingOverlay);
    document.querySelectorAll('form[method="post"]:not([data-review-form]):not([data-dashboard-submit]):not([data-no-loading])').forEach((form) => {
        form.addEventListener('submit', () => {
            if (form.checkValidity()) formLoadingOverlay.hidden = false;
        });
    });

    const showFavoriteToast = (message) => {
        const toast = document.createElement('div');
        toast.className = 'favorite-toast';
        toast.setAttribute('role', 'status');
        toast.textContent = message;
        document.body.append(toast);
        window.setTimeout(() => toast.remove(), 2600);
    };

    document.querySelectorAll('[data-favorite-toggle]').forEach((button) => {
        button.addEventListener('click', async (event) => {
            event.preventDefault();
            event.stopPropagation();
            button.disabled = true;
            try {
                const body = new FormData();
                body.set('salon_id', button.dataset.favoriteToggle);
                body.set('csrf_token', document.querySelector('meta[name="csrf-token"]')?.content || '');
                const response = await fetch('api/toggle_favorite.php', {
                    method: 'POST',
                    body,
                    headers: { Accept: 'application/json' }
                });
                const result = await response.json();
                if (!response.ok) {
                    if (response.status === 401) {
                        window.location.href = 'login.php';
                        return;
                    }
                    throw new Error(result.error || window.salonTranslate('favoriteUnavailable'));
                }
                button.setAttribute('aria-pressed', String(result.favorite));
                button.textContent = result.favorite ? '♥' : '♡';
                button.dataset.i18nAriaLabel = result.favorite ? 'removeFavorite' : 'addFavorite';
                button.setAttribute('aria-label', window.salonTranslate(button.dataset.i18nAriaLabel));
                showFavoriteToast(window.salonTranslate(result.favorite ? 'favoriteAdded' : 'favoriteRemoved'));
                if (!result.favorite && document.querySelector('[data-favorites-page]')) {
                    button.closest('.salon-card')?.remove();
                    if (!document.querySelector('.salon-card')) {
                        document.querySelector('[data-favorites-empty]')?.removeAttribute('hidden');
                    }
                }
            } catch (error) {
                showFavoriteToast(error.message || window.salonTranslate('favoriteUnavailable'));
            } finally {
                button.disabled = false;
            }
        });
    });

    const menuButton = document.querySelector('.menu-toggle');
    const navPanel = document.querySelector('.nav-panel');
    if (menuButton && navPanel) {
        menuButton.addEventListener('click', () => {
            const isOpen = menuButton.getAttribute('aria-expanded') === 'true';
            menuButton.setAttribute('aria-expanded', String(!isOpen));
            navPanel.classList.toggle('is-open', !isOpen);
            document.body.classList.toggle('menu-open', !isOpen);
        });
    }

    const revealItems = document.querySelectorAll('.reveal');
    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver((entries, currentObserver) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;
                entry.target.classList.add('is-visible');
                currentObserver.unobserve(entry.target);
            });
        }, { threshold: 0.12 });
        revealItems.forEach((item, index) => {
            item.style.setProperty('--reveal-delay', `${(index % 4) * 90}ms`);
            observer.observe(item);
        });
    } else {
        revealItems.forEach((item) => item.classList.add('is-visible'));
    }

    document.querySelectorAll('[data-category-chip]').forEach((chip) => {
        chip.addEventListener('click', () => {
            chip.classList.add('is-active');
            chip.setAttribute('aria-pressed', 'true');
            window.location.href = `salons.php?category=${encodeURIComponent(chip.dataset.categoryChip)}`;
        });
    });

    const accountRole = document.querySelector('[data-account-role]');
    const ownerFields = document.querySelector('[data-owner-fields]');
    if (accountRole && ownerFields) {
        const updateOwnerFields = () => {
            const isOwner = accountRole.value === 'salon_owner';
            ownerFields.hidden = !isOwner;
            ownerFields.querySelectorAll('input').forEach((input) => {
                input.required = isOwner && (input.name === 'salon_name' || input.name === 'salon_city');
            });
        };
        accountRole.addEventListener('change', updateOwnerFields);
        updateOwnerFields();
    }

    const searchForm = document.querySelector('[data-search-form]');
    if (searchForm) {
        searchForm.addEventListener('submit', (event) => {
            event.preventDefault();
            const input = searchForm.querySelector('[data-salon-search]');
            const query = input ? input.value.trim() : '';
            window.location.href = `salons.php?q=${encodeURIComponent(query)}`;
        });
    }

    const filtersForm = document.querySelector('[data-filters-form]');
    document.querySelectorAll('[data-sort-selector]').forEach((selector) => {
        selector.addEventListener('change', () => selector.form.submit());
    });
    const cards = [...document.querySelectorAll('.salon-card[data-search]')];
    if (filtersForm && cards.length) {
        const query = new URLSearchParams(window.location.search);
        const searchTerm = (query.get('q') || '').toLocaleLowerCase();
        const category = query.get('category') || '';
        const city = query.get('city') || '';
        const minimumRating = Number(query.get('rating') || 0);
        const maximumPrice = Number(query.get('max_price') || 0);
        let visibleCount = 0;

        cards.forEach((card) => {
            const text = (card.dataset.search || '').toLocaleLowerCase();
            const cardCity = (card.dataset.city || '').toLocaleLowerCase();
            const cardCategory = card.dataset.category || '';
            const cardPrice = Number(card.dataset.price || 0);
            const matches = (!searchTerm || text.includes(searchTerm))
                && (!category || cardCategory.toLocaleLowerCase().includes(category.toLocaleLowerCase()))
                && (!city || cardCity === city.toLocaleLowerCase())
                && Number(card.dataset.rating || 0) >= minimumRating
                && (!maximumPrice || !cardPrice || cardPrice <= maximumPrice);
            card.hidden = !matches;
            if (matches) visibleCount += 1;
        });

        const count = document.querySelector('[data-results-count]');
        if (count) count.textContent = String(visibleCount);
        const emptyState = document.querySelector('[data-empty-state]');
        if (emptyState) emptyState.hidden = visibleCount > 0;
    }

    document.querySelectorAll('[data-tab-target]').forEach((tab) => {
        tab.addEventListener('click', () => {
            const tabList = tab.closest('[role="tablist"]');
            const panelId = tab.dataset.tabTarget;
            tabList.querySelectorAll('[data-tab-target]').forEach((item) => {
                const active = item === tab;
                item.classList.toggle('is-active', active);
                item.setAttribute('aria-selected', String(active));
                const panel = document.getElementById(item.dataset.tabTarget);
                if (panel) {
                    panel.hidden = !active;
                    panel.classList.toggle('is-active', active);
                }
            });
            document.getElementById(panelId)?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        });
    });

    const bookingForm = document.querySelector('[data-booking-form]');
    if (bookingForm) {
        const serviceSelect = bookingForm.querySelector('[data-booking-service]');
        const staffSelect = bookingForm.querySelector('[data-booking-staff]');
        const dateInput = bookingForm.querySelector('[data-booking-date]');
        const timeSelect = bookingForm.querySelector('[data-booking-time]');
        const loading = bookingForm.querySelector('[data-slots-loading]');
        const slotsMessage = bookingForm.querySelector('[data-slots-message]');
        const couponInput = bookingForm.querySelector('[data-coupon-input]');
        const couponButton = bookingForm.querySelector('[data-coupon-apply]');
        const couponMessage = bookingForm.querySelector('[data-coupon-message]');
        const resolvedStaff = bookingForm.querySelector('[data-resolved-staff]');
        const discountRow = document.querySelector('[data-summary-discount]');
        const pointsRow = document.querySelector('[data-summary-points]');
        const pointsInput = bookingForm.querySelector('[data-points-input]');
        let couponDiscount = 0;
        let slotRequest = 0;
        const translate = (key) => window.salonTranslate ? window.salonTranslate(key) : key;

        const selectedServiceOption = () => serviceSelect.options[serviceSelect.selectedIndex];
        const updateServiceSummary = () => {
            const option = selectedServiceOption();
            const hasService = Boolean(option && option.value);
            const price = hasService ? Number(option.dataset.price || 0) : 0;
            const duration = hasService ? Number(option.dataset.duration || 0) : 0;
            const points = pointsInput ? Math.max(0, Number(pointsInput.value || 0)) : 0;
            const pointsDiscount = Math.floor(points / 10);
            const serviceSummary = document.querySelector('[data-summary-service]');
            const priceSummary = document.querySelector('[data-summary-price]');
            const durationSummary = document.querySelector('[data-summary-duration]');
            if (serviceSummary) serviceSummary.textContent = hasService ? (option.dataset.name || option.textContent.split('—')[0].trim()) : '—';
            if (priceSummary) priceSummary.textContent = `${Math.max(0, price - couponDiscount - pointsDiscount).toFixed(2)} EGP`;
            if (durationSummary) durationSummary.textContent = duration ? `${duration} ${translate('minutes')}` : '—';
            if (pointsRow) {
                pointsRow.hidden = pointsDiscount <= 0;
                const amount = pointsRow.querySelector('[data-summary-points-amount]');
                if (amount) amount.textContent = `−${pointsDiscount.toFixed(2)} EGP`;
            }
        };
        document.addEventListener('salon:languagechange', updateServiceSummary);
        updateServiceSummary();
        const setCouponMessage = (message, success) => {
            if (!couponMessage) return;
            couponMessage.hidden = false;
            couponMessage.textContent = message;
            couponMessage.classList.toggle('form-message--success', success);
            couponMessage.classList.toggle('form-message--error', !success);
        };
        const loadSlots = async () => {
            const requestId = ++slotRequest;
            const serviceId = serviceSelect.value;
            const date = dateInput.value;
            const staffId = staffSelect.value === 'any' ? '' : staffSelect.value;
            timeSelect.disabled = true;
            timeSelect.innerHTML = '';
            const placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = translate('chooseDateForTimes');
            timeSelect.append(placeholder);
            if (slotsMessage) slotsMessage.hidden = true;
            if (resolvedStaff) resolvedStaff.value = '';
            if (!serviceId || !date) return;

            const parameters = new URLSearchParams({
                salon_id: bookingForm.querySelector('[name="salon_id"]').value,
                service_id: serviceId,
                date,
                staff_id: staffId
            });
            const rescheduleId = bookingForm.querySelector('[data-reschedule-id]')?.value;
            const packageId = bookingForm.querySelector('[data-booking-package]')?.value;
            if (packageId && Number(packageId) > 0) parameters.set('package_id', packageId);
            if (rescheduleId && Number(rescheduleId) > 0) {
                parameters.set('exclude_appointment_id', rescheduleId);
            }
            if (loading) loading.hidden = false;
            try {
                const response = await fetch(`api/get_slots.php?${parameters.toString()}`, { headers: { Accept: 'application/json' } });
                const result = await response.json();
                if (requestId !== slotRequest) return;
                if (!response.ok) {
                    const translatedError = result.errorKey ? translate(result.errorKey) : '';
                    throw new Error(translatedError !== result.errorKey ? translatedError : result.error || translate('availabilityError'));
                }
                if (!Array.isArray(result.slots) || result.slots.length === 0) {
                    placeholder.textContent = translate('noTimesAvailable');
                    if (slotsMessage) {
                        slotsMessage.textContent = translate('noTimesAvailable');
                        slotsMessage.hidden = false;
                    }
                    return;
                }

                placeholder.textContent = translate('chooseTime');
                result.slots.forEach((slot) => {
                    const option = document.createElement('option');
                    option.value = slot.time;
                    option.textContent = slot.time;
                    option.dataset.staffId = slot.staff_id || '';
                    option.dataset.staffName = slot.staff_name || '';
                    timeSelect.append(option);
                });
                timeSelect.disabled = false;
                const selectedTime = timeSelect.dataset.selectedTime;
                if (selectedTime) {
                    timeSelect.value = selectedTime;
                    timeSelect.dispatchEvent(new Event('change'));
                }
            } catch (error) {
                if (requestId !== slotRequest) return;
                if (slotsMessage) {
                    slotsMessage.textContent = error.message || translate('availabilityError');
                    slotsMessage.hidden = false;
                }
            } finally {
                if (requestId === slotRequest && loading) loading.hidden = true;
            }
        };

        const updateDateSummary = () => {
            const dateSummary = document.querySelector('[data-summary-date]');
            if (!dateSummary) return;
            if (!dateInput.value) {
                dateSummary.textContent = '—';
                return;
            }
            const date = new Date(`${dateInput.value}T00:00:00`);
            dateSummary.textContent = new Intl.DateTimeFormat(
                document.documentElement.lang === 'ar' ? 'ar' : 'en',
                { weekday: 'short', month: 'short', day: 'numeric' }
            ).format(date);
        };

        serviceSelect.addEventListener('change', () => {
            couponDiscount = 0;
            if (couponInput) couponInput.value = '';
            if (couponMessage) couponMessage.hidden = true;
            if (discountRow) discountRow.hidden = true;
            updateServiceSummary();
            loadSlots();
        });
        if (pointsInput) pointsInput.addEventListener('input', updateServiceSummary);
        staffSelect.addEventListener('change', () => {
            const summary = document.querySelector('[data-summary-staff]');
            if (summary) {
                const option = staffSelect.options[staffSelect.selectedIndex];
                summary.textContent = staffSelect.value === 'any'
                    ? translate('anyAvailable')
                    : (option ? option.textContent : translate('anyAvailable'));
            }
            loadSlots();
        });
        dateInput.addEventListener('change', () => {
            updateDateSummary();
            loadSlots();
        });
        timeSelect.dataset.selectedTime = timeSelect.dataset.selectedTime || '';
        timeSelect.addEventListener('change', () => {
            const option = timeSelect.options[timeSelect.selectedIndex];
            const timeSummary = document.querySelector('[data-summary-time]');
            const staffSummary = document.querySelector('[data-summary-staff]');
            if (timeSummary) timeSummary.textContent = timeSelect.value || '—';
            if (resolvedStaff) resolvedStaff.value = option ? option.dataset.staffId || '' : '';
            if (staffSummary) {
                const staffOption = staffSelect.options[staffSelect.selectedIndex];
                staffSummary.textContent = staffSelect.value === 'any'
                    ? (option ? option.dataset.staffName || translate('anyAvailable') : translate('anyAvailable'))
                    : (staffOption ? staffOption.textContent : translate('anyAvailable'));
            }
        });
        updateServiceSummary();
        updateDateSummary();
        loadSlots();

        if (couponButton) {
            couponButton.addEventListener('click', async () => {
                if (!couponInput.value.trim() || !serviceSelect.value) {
                    setCouponMessage(translate('couponInvalid'), false);
                    return;
                }
                couponButton.disabled = true;
                const formData = new FormData(bookingForm);
                formData.set('coupon_code', couponInput.value.trim());
                formData.set('service_id', serviceSelect.value);
                try {
                    const response = await fetch('api/validate_coupon.php', {
                        method: 'POST',
                        body: formData,
                        headers: { Accept: 'application/json' }
                    });
                    const result = await response.json();
                    if (!response.ok || !result.valid) {
                        const translatedError = result.errorKey ? translate(result.errorKey) : '';
                        throw new Error(translatedError !== result.errorKey ? translatedError : result.error || translate('couponInvalid'));
                    }
                    couponDiscount = Number(result.coupon.discount || 0);
                    setCouponMessage(translate('couponApplied'), true);
                    if (discountRow) {
                        discountRow.hidden = false;
                        const amount = discountRow.querySelector('[data-summary-discount-amount]');
                        if (amount) amount.textContent = `−${couponDiscount.toFixed(2)} EGP`;
                    }
                    updateServiceSummary();
                } catch (error) {
                    couponDiscount = 0;
                    if (discountRow) discountRow.hidden = true;
                    setCouponMessage(error.message || translate('couponInvalid'), false);
                    updateServiceSummary();
                } finally {
                    couponButton.disabled = false;
                }
            });
        }
    }

    const reviewDialog = document.querySelector('[data-review-dialog]');
    document.querySelectorAll('[data-review-open]').forEach((button) => {
        button.addEventListener('click', () => {
            const appointmentField = reviewDialog.querySelector('[data-review-appointment]');
            appointmentField.value = button.dataset.reviewOpen;
            reviewDialog.showModal();
        });
    });
    document.querySelector('[data-review-close]')?.addEventListener('click', () => reviewDialog.close());
    if (reviewDialog) {
        reviewDialog.addEventListener('click', (event) => {
            if (event.target === reviewDialog) reviewDialog.close();
        });
    }
    const reviewForm = document.querySelector('[data-review-form]');
    if (reviewForm) {
        reviewForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            const message = reviewForm.querySelector('[data-review-message]');
            const submit = reviewForm.querySelector('[type="submit"]');
            submit.disabled = true;
            try {
                const response = await fetch(reviewForm.action, {
                    method: 'POST',
                    body: new FormData(reviewForm),
                    headers: { Accept: 'application/json' }
                });
                const result = await response.json();
                if (!response.ok) {
                    const translatedError = result.errorKey ? window.salonTranslate(result.errorKey) : '';
                    throw new Error(translatedError !== result.errorKey ? translatedError : result.error || window.salonTranslate('networkError'));
                }
                const appointmentId = reviewForm.querySelector('[data-review-appointment]').value;
                const reviewButton = [...document.querySelectorAll('[data-review-open]')]
                    .find((button) => button.dataset.reviewOpen === appointmentId);
                if (reviewButton) {
                    const submitted = document.createElement('span');
                    submitted.className = 'reviewed-note';
                    submitted.textContent = window.salonTranslate('reviewSubmitted');
                    reviewButton.replaceWith(submitted);
                }
                message.textContent = window.salonTranslate('reviewSent');
                message.hidden = false;
                message.classList.add('form-message--success');
                window.setTimeout(() => reviewDialog.close(), 900);
            } catch (error) {
                message.textContent = error.message || window.salonTranslate('networkError');
                message.hidden = false;
                message.classList.add('form-message--error');
            } finally {
                submit.disabled = false;
            }
        });
    }
})();
