import './bootstrap';
import './character-counts';
import './resident-concerns';
import './sms-enrollment';
import { translate, translationKey } from './translations';

const t = (key, parameters = {}) => translate(key, document.documentElement.lang, parameters);
const localizedText = (node, message) => {
    node.dataset.i18n = translationKey(message);
    node.textContent = t(message);
};

document.querySelectorAll('[data-certificate-request-fields]').forEach((form) => {
    const type = form.querySelector('[name="request_type"]');
    const subject = form.querySelector('[data-request-subject-label]');
    const subjectInput = form.querySelector('[data-request-subject-input]');
    const details = form.querySelector('[data-request-details-label]');
    const subjectHint = form.querySelector('[data-request-subject-hint]');
    const detailsHint = form.querySelector('[data-request-details-hint]');
    const update = () => {
        const residency = type?.value === 'Certificate of Residency';
        localizedText(subject, 'Purpose');
        if (subjectInput) subjectInput.maxLength = residency ? 255 : 160;
        localizedText(details, residency ? 'Additional details for HOA review (not printed)' : 'Description');
        subjectHint.hidden = !residency;
        detailsHint.hidden = !residency;
        if (residency) {
            localizedText(subjectHint, 'Maximum 255 characters; the purpose must fit on one printed line.');
            localizedText(detailsHint, 'Additional details are for HOA review and will not be printed on the certificate.');
        }
    };
    type?.addEventListener('change', update);
    window.addEventListener('hoa:locale', update);
    update();
});
import { confirm, handleRequestError } from './alerts';

document.querySelectorAll('[data-confirm-profile]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        if (form.dataset.confirmed === 'true') {
            if (form.dataset.submitted === 'true') event.preventDefault();
            form.dataset.submitted = 'true';
            return;
        }

        event.preventDefault();

        if (form.dataset.confirming === 'true') return;
        form.dataset.confirming = 'true';
        try {
            const result = await confirm({
                title: t('Save profile changes?'),
                text: t('Your contact and property details will be updated.'),
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: t('Save changes'),
                cancelButtonText: t('Keep editing'),
                reverseButtons: true,
                focusCancel: true,
            });

            if (result.isConfirmed) {
                form.dataset.confirmed = 'true';
                form.requestSubmit();
            }
        } catch (error) {
            void handleRequestError(error);
        } finally {
            delete form.dataset.confirming;
        }
    });
});

document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.passwordToggle);
        if (! input) {
            return;
        }

        const selectionStart = input.selectionStart;
        const selectionEnd = input.selectionEnd;
        const showing = input.type === 'text';
        input.type = showing ? 'password' : 'text';
        button.setAttribute('aria-pressed', String(!showing));
        button.setAttribute('aria-label', t(showing ? 'Show password' : 'Hide password'));
        button.querySelectorAll('.password-eye').forEach((icon) => {
            icon.hidden = icon.classList.contains(showing ? 'password-eye-hide' : 'password-eye-show');
        });
        input.focus({ preventScroll: true });
        if (selectionStart !== null && selectionEnd !== null) {
            input.setSelectionRange(selectionStart, selectionEnd);
        }
    });
});

document.querySelectorAll('[data-review-registration]').forEach((form) => {
    const password = form.querySelector('#password');
    const confirmation = form.querySelector('#password_confirmation');
    const email = form.querySelector('#email');
    const emailMessage = form.querySelector('#email-availability-message');
    const ownershipType = form.querySelector('#ownership_type');
    const addressMessage = form.querySelector('#address-availability-message');
    const landlordSelector = form.querySelector('#landlord_selector');
    const landlordName = form.querySelector('#landlord_name');
    const landlordToken = form.querySelector('#landlord_token');
    const landlordMessage = form.querySelector('#landlord-availability-message');
    const addressFields = ['phase_suffix', 'block', 'lot']
        .map((id) => form.querySelector(`#${id}`))
        .filter(Boolean);
    const leaseStart = form.querySelector('#lease_start_date');
    const leaseEnd = form.querySelector('#lease_end_date');
    const submit = form.querySelector('[type="submit"]');
    const originalSubmitLabel = submit?.textContent;
    const requirements = {
        length: (value) => value.length >= 12,
        uppercase: (value) => /[A-Z]/.test(value),
        lowercase: (value) => /[a-z]/.test(value),
        number: (value) => /\d/.test(value),
        symbol: (value) => /[^A-Za-z0-9]/.test(value),
    };
    let emailAvailable = null;
    let emailCheckPending = false;
    let emailCheckController = null;
    let emailCheckTimer = null;
    let emailRequestSequence = 0;
    let addressAvailable = null;
    let addressCheckPending = false;
    let addressCheckController = null;
    let addressCheckTimer = null;
    let addressRequestSequence = 0;
    const addressCache = new Map();
    let landlordValid = null;
    let landlordCheckPending = false;
    let landlordCheckController = null;
    let landlordCheckTimer = null;
    let landlordRequestSequence = 0;
    let registrationSubmissionPending = false;
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        registrationSubmissionPending = false;
        if (submit) {
            submit.disabled = false;
            submit.textContent = originalSubmitLabel;
        }
    });

    const updateEmailMessage = (message, state = 'neutral') => {
        if (!emailMessage || !email) {
            return;
        }

        localizedText(emailMessage, message);
        emailMessage.hidden = message === '';
        emailMessage.dataset.state = state;
        email.classList.toggle('is-invalid', state === 'error');
        email.classList.toggle('is-valid', state === 'success');
        email.setAttribute('aria-invalid', state === 'error' ? 'true' : 'false');
    };

    const checkEmailAvailability = async () => {
        if (!email || !emailMessage) {
            return true;
        }

        const value = email.value.trim().toLowerCase();
        emailCheckController?.abort();
        const sequence = ++emailRequestSequence;
        emailCheckPending = false;
        emailAvailable = null;
        if (!value || !email.checkValidity()) {
            updateEmailMessage('');
            return true;
        }

        emailCheckController = new AbortController();
        emailCheckPending = true;
        updateEmailMessage('Checking email availability…');

        try {
            const response = await fetch(`${form.dataset.emailAvailabilityUrl}?email=${encodeURIComponent(value)}`, {
                headers: { Accept: 'application/json' },
                signal: emailCheckController.signal,
            });
            if (sequence !== emailRequestSequence) {
                return true;
            }
            if (!response.ok) {
                emailAvailable = null;
                updateEmailMessage('Email availability could not be checked. You can still submit to validate it.');
                return true;
            }

            const result = await response.json();
            if (sequence !== emailRequestSequence) {
                return true;
            }
            emailAvailable = result.available === true;
            updateEmailMessage(
                emailAvailable ? 'Email address is available.' : 'This email address is already registered or reserved.',
                emailAvailable ? 'success' : 'error',
            );
            return emailAvailable;
        } catch (error) {
            if (error.name !== 'AbortError' && sequence === emailRequestSequence) {
                emailAvailable = null;
                updateEmailMessage('Email availability could not be checked. You can still submit to validate it.');
            }
            return true;
        } finally {
            if (sequence === emailRequestSequence) {
                emailCheckPending = false;
            }
        }
    };

    email?.addEventListener('input', () => {
        window.clearTimeout(emailCheckTimer);
        emailRequestSequence += 1;
        emailCheckController?.abort();
        emailCheckPending = false;
        emailAvailable = null;
        updateEmailMessage('');
        emailCheckTimer = window.setTimeout(() => checkEmailAvailability(), 350);
    });
    email?.addEventListener('blur', () => {
        window.clearTimeout(emailCheckTimer);
        checkEmailAvailability();
    });

    const canonicalAddressPart = (value, prefixes = []) => {
        let part = value
            .normalize('NFKC')
            .trim()
            .toUpperCase()
            .replace(/[^\p{L}\p{N}]+/gu, ' ')
            .replace(/\s+/g, ' ');
        const first = part.split(' ')[0];
        if (prefixes.includes(first)) {
            part = part.slice(first.length).trim();
        }

        return part;
    };

    const addressSignature = () => {
        const values = Object.fromEntries(addressFields.map((field) => [field.id, field.value]));
        return JSON.stringify([
            ownershipType?.value || '',
            (values.phase_suffix || '').trim().toUpperCase(),
            canonicalAddressPart(values.block || '', ['BLOCK', 'BLK', 'B']),
            canonicalAddressPart(values.lot || '', ['LOT', 'L']),
        ]);
    };

    const updateAddressMessage = (message, state = 'neutral') => {
        if (!addressMessage) {
            return;
        }

        localizedText(addressMessage, message);
        addressMessage.hidden = message === '';
        addressMessage.dataset.state = state;
        addressFields.forEach((field) => {
            field.classList.toggle('is-invalid', state === 'error');
            field.classList.toggle('is-valid', state === 'success');
            field.setAttribute('aria-invalid', state === 'error' ? 'true' : 'false');
        });
    };

    const addressIsComplete = () => addressFields.length === 4
        && addressFields.every((field) => field.value.trim() !== '' && field.checkValidity());

    const checkAddressAvailability = async (force = false) => {
        if (!addressMessage || !form.dataset.addressAvailabilityUrl || !addressIsComplete()) {
            addressAvailable = null;
            updateAddressMessage('');
            return true;
        }

        const signature = addressSignature();
        if (!force && addressCache.has(signature)) {
            const cached = addressCache.get(signature);
            addressAvailable = cached.available;
            updateAddressMessage(cached.message, cached.available ? 'success' : 'error');
            return cached.available;
        }

        addressCheckController?.abort();
        addressCheckController = new AbortController();
        const sequence = ++addressRequestSequence;
        addressCheckPending = true;
        addressAvailable = null;
        updateAddressMessage('Checking address availability…');

        const payload = Object.fromEntries(addressFields.map((field) => [field.name, field.value]));
        payload.ownership_type = ownershipType?.value || 'Owner';

        try {
            const response = await fetch(form.dataset.addressAvailabilityUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': form.querySelector('input[name="_token"]')?.value || '',
                },
                body: JSON.stringify(payload),
                signal: addressCheckController.signal,
            });
            if (sequence !== addressRequestSequence) {
                return true;
            }
            if (!response.ok) {
                addressAvailable = null;
                updateAddressMessage('Address availability could not be checked. You can still submit to validate it.');
                return true;
            }

            const result = await response.json();
            if (sequence !== addressRequestSequence) {
                return true;
            }
            addressAvailable = result.available === true;
            const allowedMessage = payload.ownership_type === 'Tenant'
                ? 'This address can be used for a Tenant application.'
                : payload.ownership_type === 'Co-owner'
                    ? 'This address can be used for a Co-owner application.'
                    : 'This address is available.';
            const outcome = {
                available: addressAvailable,
                message: result.message || (addressAvailable
                    ? allowedMessage
                    : 'This address is already registered. Please use a different address.'),
            };
            addressCache.set(signature, outcome);
            updateAddressMessage(outcome.message, outcome.available ? 'success' : 'error');
            return outcome.available;
        } catch (error) {
            if (error.name !== 'AbortError' && sequence === addressRequestSequence) {
                addressAvailable = null;
                updateAddressMessage('Address availability could not be checked. You can still submit to validate it.');
            }
            return true;
        } finally {
            if (sequence === addressRequestSequence) {
                addressCheckPending = false;
            }
        }
    };

    const scheduleAddressCheck = () => {
        window.clearTimeout(addressCheckTimer);
        addressCheckController?.abort();
        addressRequestSequence += 1;
        addressCheckPending = false;
        addressAvailable = null;
        updateAddressMessage('');
        if (addressIsComplete()) {
            addressCheckTimer = window.setTimeout(() => checkAddressAvailability(), 500);
        }
    };

    const updateLandlordMessage = (message, state = 'neutral') => {
        if (!landlordMessage || !landlordSelector) {
            return;
        }

        localizedText(landlordMessage, message);
        landlordMessage.hidden = message === '';
        landlordMessage.dataset.state = state;
        landlordSelector.classList.toggle('is-invalid', state === 'error');
        landlordSelector.classList.toggle('is-valid', state === 'success');
        landlordSelector.setAttribute('aria-invalid', state === 'error' ? 'true' : 'false');
    };

    const landlordCheckIsComplete = () => ownershipType?.value === 'Tenant' && addressIsComplete();

    const resetLandlordSelection = (message = 'Complete the property address to find registered landlords.') => {
        if (!landlordSelector || !landlordName || !landlordToken) {
            return;
        }

        landlordSelector.replaceChildren(new Option(t(message), ''));
        landlordSelector.disabled = ownershipType?.value !== 'Tenant';
        landlordName.value = '';
        landlordToken.value = '';
        landlordValid = ownershipType?.value !== 'Tenant' ? true : null;
    };

    const checkLandlordAvailability = async () => {
        if (ownershipType?.value !== 'Tenant') {
            resetLandlordSelection();
            landlordValid = true;
            updateLandlordMessage('');
            return true;
        }
        if (!landlordMessage || !landlordSelector || !form.dataset.landlordAvailabilityUrl || !landlordCheckIsComplete()) {
            resetLandlordSelection();
            landlordValid = null;
            updateLandlordMessage('Complete the property address to find registered landlords.');
            return false;
        }
        if (landlordToken?.value && landlordSelector.value === landlordToken.value) {
            landlordValid = true;
            return true;
        }

        landlordCheckController?.abort();
        landlordCheckController = new AbortController();
        const sequence = ++landlordRequestSequence;
        landlordCheckPending = true;
        landlordValid = null;
        resetLandlordSelection('Loading registered landlords…');
        landlordSelector.disabled = true;
        updateLandlordMessage('Loading registered landlords…');

        const payload = Object.fromEntries(addressFields.map((field) => [field.name, field.value]));

        try {
            const response = await fetch(form.dataset.landlordAvailabilityUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': form.querySelector('input[name="_token"]')?.value || '',
                },
                body: JSON.stringify(payload),
                signal: landlordCheckController.signal,
            });
            if (sequence !== landlordRequestSequence) {
                return true;
            }
            if (!response.ok) {
                landlordValid = null;
                resetLandlordSelection('Registered landlords are temporarily unavailable.');
                updateLandlordMessage('Registered landlords are temporarily unavailable. Please try again.', 'error');
                return false;
            }

            const result = await response.json();
            const options = Array.isArray(result.options) ? result.options : [];
            resetLandlordSelection(options.length > 0 ? 'Select your registered landlord.' : 'No registered landlord found.');
            landlordSelector.disabled = options.length === 0;
            options.forEach((option) => landlordSelector.add(new Option(option.label, option.token)));

            const previousName = landlordSelector.dataset.previousLandlord;
            const previousOption = Array.from(landlordSelector.options).find((option) => option.text === previousName);
            if (previousOption) {
                landlordSelector.value = previousOption.value;
                landlordName.value = previousOption.text;
                landlordToken.value = previousOption.value;
                landlordValid = true;
                landlordSelector.dataset.previousLandlord = '';
                updateLandlordMessage('Registered landlord selected.', 'success');
                return true;
            }

            landlordValid = false;
            updateLandlordMessage(result.message || (options.length > 0
                ? 'Select your registered landlord.'
                : 'No registered landlord was found for this property. Check the address or contact the HOA.'), options.length > 0 ? 'neutral' : 'error');
            return false;
        } catch (error) {
            if (error.name !== 'AbortError' && sequence === landlordRequestSequence) {
                landlordValid = null;
                resetLandlordSelection('Registered landlords are temporarily unavailable.');
                updateLandlordMessage('Registered landlords are temporarily unavailable. Please try again.', 'error');
            }
            return false;
        } finally {
            if (sequence === landlordRequestSequence) {
                landlordCheckPending = false;
            }
        }
    };

    const scheduleLandlordCheck = () => {
        window.clearTimeout(landlordCheckTimer);
        landlordCheckController?.abort();
        landlordRequestSequence += 1;
        landlordCheckPending = false;
        resetLandlordSelection();
        updateLandlordMessage(ownershipType?.value === 'Tenant'
            ? 'Complete the property address to find registered landlords.'
            : '');
        if (landlordCheckIsComplete()) {
            landlordCheckTimer = window.setTimeout(() => checkLandlordAvailability(), 500);
        }
    };

    addressFields.forEach((field) => {
        field.addEventListener('change', () => { scheduleAddressCheck(); scheduleLandlordCheck(); });
        field.addEventListener('input', () => {
            scheduleAddressCheck();
            scheduleLandlordCheck();
        });
        field.addEventListener('blur', () => {
            if (field.id === 'phase_suffix') {
                field.value = field.value.trim().toUpperCase();
            }
            window.clearTimeout(addressCheckTimer);
            checkAddressAvailability();
            window.clearTimeout(landlordCheckTimer);
            checkLandlordAvailability();
        });
    });
    landlordSelector?.addEventListener('change', () => {
        const selected = landlordSelector.selectedOptions[0];
        landlordName.value = selected?.value ? selected.text : '';
        landlordToken.value = selected?.value || '';
        landlordValid = Boolean(selected?.value);
        updateLandlordMessage(landlordValid ? 'Registered landlord selected.' : 'Select your registered landlord.', landlordValid ? 'success' : 'error');
    });
    ownershipType?.addEventListener('change', () => {
        scheduleAddressCheck();
        scheduleLandlordCheck();
    });
    form.addEventListener('ownership-type-changed', () => {
        scheduleAddressCheck();
        scheduleLandlordCheck();
    });

    const updatePasswordState = () => {
        if (!password || !confirmation) {
            return true;
        }

        const value = password.value;
        const passwordValid = Object.values(requirements).every((check) => check(value));
        const confirmationValid = confirmation.value.length > 0 && confirmation.value === value;

        Object.entries(requirements).forEach(([name, check]) => {
            const item = form.querySelector(`[data-password-requirement="${name}"]`);
            if (!item) {
                return;
            }

            const valid = check(value);
            item.classList.toggle('is-valid', valid);
            item.classList.toggle('is-invalid', value.length > 0 && !valid);
        });

        password.classList.toggle('is-valid', passwordValid);
        password.classList.toggle('is-invalid', value.length > 0 && !passwordValid);
        password.setAttribute('aria-invalid', passwordValid || value.length === 0 ? 'false' : 'true');

        const confirmationStatus = form.querySelector('#password-confirmation-status');
        if (confirmationStatus) {
            localizedText(confirmationStatus, confirmation.value.length === 0
                ? ''
                : confirmationValid ? 'Passwords match.' : 'Passwords do not match.');
            confirmationStatus.classList.toggle('hoa-error-text', confirmation.value.length > 0 && !confirmationValid);
        }

        confirmation.classList.toggle('is-valid', confirmationValid);
        confirmation.classList.toggle('is-invalid', confirmation.value.length > 0 && !confirmationValid);
        confirmation.setAttribute('aria-invalid', confirmationValid || confirmation.value.length === 0 ? 'false' : 'true');

        return passwordValid && confirmationValid;
    };

    password?.addEventListener('input', updatePasswordState);
    confirmation?.addEventListener('input', updatePasswordState);

    const updateLeaseDateState = () => {
        if (!leaseStart || !leaseEnd) {
            return true;
        }

        const tenant = ownershipType?.value === 'Tenant';
        leaseEnd.min = leaseStart.value || '';
        const invalid = tenant
            && leaseStart.value !== ''
            && leaseEnd.value !== ''
            && leaseEnd.value <= leaseStart.value;
        const messageId = 'lease-end-date-error';
        let message = form.querySelector(`#${messageId}`);

        if (invalid && !message) {
            message = document.createElement('p');
            message.id = messageId;
            message.className = 'hoa-error-text';
            message.setAttribute('role', 'alert');
            leaseEnd.insertAdjacentElement('afterend', message);
        }

        if (message) {
            localizedText(message, invalid
                ? 'The lease end date must be after the lease start date.'
                : '');
            message.hidden = !invalid;
        }

        leaseEnd.classList.toggle('is-invalid', invalid);
        leaseEnd.setAttribute('aria-invalid', invalid ? 'true' : 'false');

        return !invalid;
    };

    const setRealtimeFieldMessage = (field, message) => {
        if (!field) {
            return;
        }

        const messageId = `${field.id}-realtime-error`;
        let messageElement = form.querySelector(`#${messageId}`);
        if (!messageElement) {
            messageElement = document.createElement('p');
            messageElement.id = messageId;
            messageElement.className = 'hoa-error-text';
            messageElement.setAttribute('role', 'alert');
            field.insertAdjacentElement('afterend', messageElement);
        }

        localizedText(messageElement, message);
        messageElement.hidden = message === '';
        field.classList.toggle('is-invalid', message !== '');
        field.setAttribute('aria-invalid', message !== '' ? 'true' : 'false');
        if (field.id === 'verification_document') {
            const describedBy = new Set((field.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
            describedBy.add(messageId);
            field.setAttribute('aria-describedby', [...describedBy].join(' '));
        }
    };

    const updateRealtimeFieldState = () => {
        const tenant = ownershipType?.value === 'Tenant';
        let valid = true;
        const contactFields = [form.querySelector('#contact_number'), form.querySelector('#landlord_contact')];
        contactFields.forEach((field) => {
            if (!field || (field.id === 'landlord_contact' && !tenant)) {
                return;
            }

            const invalid = field.value !== '' && !/^09[0-9]{9}$/.test(field.value);
            setRealtimeFieldMessage(field, invalid ? 'Enter an 11-digit mobile number beginning with 09.' : '');
            valid = valid && !invalid;
        });

        const dateOfBirth = form.querySelector('#date_of_birth');
        if (dateOfBirth) {
            const invalid = dateOfBirth.value !== '' && dateOfBirth.value > dateOfBirth.max;
            setRealtimeFieldMessage(dateOfBirth, invalid ? 'Date of birth must be before today.' : '');
            valid = valid && !invalid;
        }

        const requiredTenantFields = [
            [form.querySelector('#landlord_selector'), 'Select your registered landlord.'],
            [form.querySelector('#lease_start_date'), 'Enter the lease start date.'],
            [form.querySelector('#lease_end_date'), 'Enter the lease end date.'],
        ];
        requiredTenantFields.forEach(([field, message]) => {
            if (!field || !tenant) {
                return;
            }

            const invalid = field.value.trim() === '';
            setRealtimeFieldMessage(field, invalid ? message : '');
            valid = valid && !invalid;
        });

        const document = form.querySelector('#verification_document');
        if (document && !document.files?.length) {
            setRealtimeFieldMessage(document, 'Upload a verification document to submit your application.');
            valid = false;
        } else if (document?.files?.length) {
            const file = document.files[0];
            const allowed = ['application/pdf', 'image/jpeg', 'image/png'];
            const invalid = file.size > 10 * 1024 * 1024 || !allowed.includes(file.type) || !/\.(pdf|jpe?g|png)$/i.test(file.name);
            setRealtimeFieldMessage(document, invalid ? 'Upload a PDF, JPG, JPEG, or PNG file up to 10 MB.' : '');
            valid = valid && !invalid;
        }

        return valid;
    };

    leaseStart?.addEventListener('input', updateLeaseDateState);
    const verificationDocument = form.querySelector('#verification_document');
    verificationDocument?.addEventListener('invalid', event => {
        event.preventDefault();
        updateRealtimeFieldState();
        verificationDocument.focus();
    });
    if (verificationDocument?.getAttribute('aria-invalid') === 'true') {
        requestAnimationFrame(() => verificationDocument.focus());
    }
    leaseStart?.addEventListener('change', updateLeaseDateState);
    leaseEnd?.addEventListener('input', updateLeaseDateState);
    leaseEnd?.addEventListener('change', updateLeaseDateState);
    ownershipType?.addEventListener('change', updateLeaseDateState);
    form.addEventListener('ownership-type-changed', updateLeaseDateState);
    form.addEventListener('ownership-type-changed', updateRealtimeFieldState);
    form.querySelectorAll('input, select').forEach((field) => {
        field.addEventListener('input', updateRealtimeFieldState);
        field.addEventListener('change', updateRealtimeFieldState);
    });

    form.addEventListener('submit', async (event) => {
        if (form.dataset.confirmed === 'true') {
            if (form.dataset.submitted === 'true') { event.preventDefault(); return; }
            form.dataset.submitted = 'true';
            submit?.setAttribute('disabled', 'disabled');
            if (submit) {
                localizedText(submit, 'Submitting application…');
            }
            return;
        }

        event.preventDefault();

        if (registrationSubmissionPending) {
            return;
        }

        registrationSubmissionPending = true;
        try {
        window.clearTimeout(emailCheckTimer);
        window.clearTimeout(addressCheckTimer);
        window.clearTimeout(landlordCheckTimer);
        const [emailIsAvailable, propertyAddressIsAvailable, landlordIsValid] = await Promise.all([
            emailAvailable === true ? true : checkEmailAvailability(),
            checkAddressAvailability(true),
            checkLandlordAvailability(true),
        ]);
        if (!updatePasswordState() || !updateLeaseDateState() || !updateRealtimeFieldState() || !emailIsAvailable || !propertyAddressIsAvailable || !landlordIsValid || emailCheckPending || addressCheckPending || landlordCheckPending) {
            registrationSubmissionPending = false;
            const passwordMeetsRequirements = password
                && Object.values(requirements).every((check) => check(password.value));
            if (!updateLeaseDateState()) {
                leaseEnd?.focus();
            } else if (!landlordIsValid) {
                landlordSelector?.focus();
            } else if (!propertyAddressIsAvailable) {
                addressFields[0]?.focus();
            } else if (!emailIsAvailable) {
                email?.focus();
            } else if (form.querySelector('#verification_document')?.getAttribute('aria-invalid') === 'true') {
                form.querySelector('#verification_document').focus();
            } else {
                (passwordMeetsRequirements ? confirmation : password)?.focus();
            }
            return;
        }

        const data = new FormData(form);
        const result = await confirm({
            title: t('Review your application'),
            text: t(':name — Phase 1 - :phase, Block :block, Lot :lot. Submit this information for HOA review?', { name: `${data.get('first_name')} ${data.get('last_name')}`, phase: String(data.get('phase_suffix') || '').trim().toUpperCase(), block: data.get('block'), lot: data.get('lot') }),
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: t('Submit application'),
            cancelButtonText: t('Keep editing'),
            reverseButtons: true,
            focusCancel: true,
        });

        if (result.isConfirmed) {
            form.dataset.confirmed = 'true';
            submit?.setAttribute('disabled', 'disabled');
            if (submit) {
                localizedText(submit, 'Submitting application…');
            }
            form.requestSubmit();
        } else {
            registrationSubmissionPending = false;
        }
        } catch (error) {
            void handleRequestError(error);
        } finally {
            if (form.dataset.submitted !== 'true') registrationSubmissionPending = false;
        }
    });
});

document.querySelectorAll('[data-auth-submit]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (form.dataset.submitted === 'true') { event.preventDefault(); return; }
        form.dataset.submitted = 'true';
        const button = form.querySelector('[type="submit"]');
        if (!button) {
            return;
        }

        button.disabled = true;
        button.dataset.originalLabel = button.textContent;
        localizedText(button, 'Signing in…');
    });
});

window.addEventListener('pageshow', event => {
    if (!event.persisted) return;
    document.querySelectorAll('[data-auth-submit], [data-confirm-profile], [data-review-registration]').forEach(form => {
        delete form.dataset.submitted;
        delete form.dataset.confirmed;
        delete form.dataset.confirming;
        form.querySelectorAll('[type="submit"]').forEach(button => {
            button.disabled = false;
            if (button.dataset.originalLabel) button.textContent = button.dataset.originalLabel;
        });
    });
});
