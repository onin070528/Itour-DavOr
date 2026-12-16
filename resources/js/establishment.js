import Alpine from 'alpinejs';
import { createSignImage } from './qr_sign_image';
import { newSubmissionKey } from './submission_key';
import { fetchWithTimeout, isRequestTimeout } from './fetch_timeout';
import { queueCheckin } from './offline_checkin_queue';
import { arrivalConnectionMessage, arrivalErrorMessage } from './arrival_submit_errors';
import { formatContactValue } from './contact_number';
import {
    MAX_COUNT, NAMED_BUCKETS, assignmentStatus, bucketSums, countOf, effectiveRowTotal, filterOptions, genderUnknownCount,
    originsPayload, remainderSuggestion, rowTotal, searchKey, sexSums, stepCount,
} from './group_breakdown';

/**
 * Time limit for saving an arrival. Retrying after a timeout is safe: the
 * same submissionKey is sent again, so the server saves the group only once.
 */
const ARRIVAL_SUBMIT_TIMEOUT_MS = 30000;

/**
 * Arrival forms built with Alpine.js (see arrivalForm() below): the
 * establishment's Record Arrival page and the public QR Check-in form
 * (resources/views/lgu/establishmentQR.blade.php, public mode). The QR code
 * page (resources/views/establishment/qr.blade.php) needs no JS — its
 * Download and Print Poster buttons are plain links to the QrCodeController
 * endpoints.
 *
 * Alpine is scoped to this bundle only (not app.js/dashboard.js, which stay
 * on the rest of the app's plain data-attribute JS convention) since the
 * arrival forms are the only pages in this codebase built with it.
 */
/** Next client-side id for a Group Breakdown row (an x-for key only). */
let intNextOriginRowId = 1;

/** Origin rows from the view, each given a key for x-for. */
function withRowIds(rows) {
    return (rows ?? []).map((row) => ({ legacyName: null, legacyNote: null, ...row, id: intNextOriginRowId++ }));
}

/**
 * Marks a row an older record saved as total only, so its card keeps the
 * switch between that total and Male / Female; new rows never get it.
 */
function markOlderTotalOnly(row) {
    return { ...row, olderTotalOnly: Boolean(row.totalOnly) };
}

document.addEventListener('DOMContentLoaded', () => {
    initQrActions();
    initArrivalRecordsLive();
});

/** How often the Arrival Records page checks for new or changed arrivals. */
const ARRIVAL_RECORDS_CHECK_MS = 10000;

/**
 * Arrival Records: shows a new arrival (a tourist's QR check-in, or one
 * recorded on another device) without leaving the page. While the page is
 * visible it asks the server every few seconds — and right away when the
 * tab is shown again or restored by the Back button — whether this
 * establishment's arrivals changed. If so the page reloads, unless a record
 * is open or a filter is being typed, in which case a notice offers to
 * show them instead, so nothing the staff are reading disappears.
 */
function initArrivalRecordsLive() {
    const objNotice = document.querySelector('[data-arrival-records-live]');
    if (!objNotice) return;

    const strChangesUrl = objNotice.dataset.changesUrl;
    let strVersion = objNotice.dataset.version;
    let blnChecking = false;

    const isStaffBusy = () => {
        const blnModalOpen = document.querySelector('[data-modal]:not(.hidden)') !== null;
        const objActive = document.activeElement;
        const blnTyping = objActive !== null && ['INPUT', 'SELECT', 'TEXTAREA'].includes(objActive.tagName);
        return blnModalOpen || blnTyping;
    };

    const checkForChanges = async () => {
        if (blnChecking || document.visibilityState !== 'visible') return;
        blnChecking = true;
        try {
            const objResponse = await fetchWithTimeout(strChangesUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' }, ARRIVAL_RECORDS_CHECK_MS);
            if (!objResponse.ok) return;
            const { version: strLatest } = await objResponse.json();
            if (!strLatest || strLatest === strVersion) return;

            if (isStaffBusy()) {
                strVersion = strLatest;
                objNotice.hidden = false;
                return;
            }
            window.location.reload();
        } catch {
            // Offline or a slow link: try again on the next check.
        } finally {
            blnChecking = false;
        }
    };

    objNotice.querySelector('[data-arrival-records-reload]')?.addEventListener('click', () => window.location.reload());
    document.addEventListener('visibilitychange', checkForChanges);
    window.addEventListener('pageshow', (objEvent) => {
        if (objEvent.persisted) checkForChanges();
    });
    window.setInterval(checkForChanges, ARRIVAL_RECORDS_CHECK_MS);
}

function initQrActions() {
    // The QR page shows two cards (check-in and feedback); each card's own
    // buttons act on that card only.
    document.querySelectorAll('[data-qr-card]').forEach((card) => {
        card.querySelector('[data-qr-card-print]')?.addEventListener('click', () => {
            card.classList.add('qr-print-target');
            window.print();
            card.classList.remove('qr-print-target');
        });

        // Saves the whole sign as displayed, not only the QR code.
        card.querySelector('[data-qr-card-download]')?.addEventListener('click', async (e) => {
            const sign = card.querySelector('.qr-sign');
            if (!sign) return;

            const filename = e.currentTarget.dataset.qrFilename || 'qr-code.png';

            try {
                const url = URL.createObjectURL(await createSignImage(sign));
                const a = document.createElement('a');
                a.href = url;
                a.download = filename;
                document.body.appendChild(a);
                a.click();
                a.remove();
                URL.revokeObjectURL(url);
            } catch (error) {
                console.error(error);
                window.alert('The image could not be created. Please use Print QR Code instead.');
            }
        });
    });
}

/**
 * Alpine component backing both arrival forms, aligned with DOT Form DTA-1:
 * a required reported total (asked once, at the top) and the optional
 * Group Breakdown — origin rows (This City/Municipality, Other
 * City/Municipality in Davao Oriental, one row per Other Province, one row
 * per Foreign Country), each asking only Male and Female. When only one
 * place is chosen the whole group is from there; with several places each
 * counts its Male + Female. A blank box is "not specified" and is sent as
 * null — never as zero, never guessed; visitors not assigned to a place
 * are recorded as Not Specified. A card with only Male or only Female
 * filled offers a one-tap "are they all male / female?" that changes
 * nothing unless tapped. Total-only rows exist only on older records.
 * The arithmetic lives in resources/js/group_breakdown.js; the server
 * (App\Services\ArrivalRecorder, shared by both forms) stays authoritative.
 *
 * `config` comes from the view: actionUrl, method (POST to record, PUT to
 * edit), isEdit, isPublic, reasonRequired, defaultDate, openSections,
 * residenceLabels, originOptions ({provinces, countries}, each {pinned,
 * all}) and the initial values (initial.origins = the starting rows).
 *
 * Staff mode (Record Arrival) sends the visit date, the optional lead
 * visitor name and, when editing, the reason; results show as toasts.
 * Public mode (QR Check-in) has no date field — the server records today's
 * date — and sends the required name and contact number plus the honeypot;
 * errors show inline, and a success shows the success step, the submit
 * staying disabled until "Register Another Group".
 *
 * The Group Breakdown starts open and can be collapsed; a collapsed
 * section keeps its rows and they are still saved. Assigning more visitors
 * than the total shows a warning only: the form still submits, and the
 * counts are saved as entered (never capped).
 */
function arrivalForm(config) {
    return {
        today: config.defaultDate,
        submitting: false,
        submitted: false,
        serverError: '',
        successSummary: '',
        savedOffline: false,
        submissionKey: newSubmissionKey(),
        reason: '',
        openSections: { residence: true, ...config.openSections },
        picker: { open: false, bucket: null, query: '' },
        ...structuredClone(config.initial),
        origins: withRowIds(structuredClone(config.initial.origins ?? [])).map(markOlderTotalOnly),

        /** A box's value as a whole number, or null when left blank. */
        count(value) {
            return countOf(value);
        },

        toggleSection(section) {
            this.openSections[section] = !this.openSections[section];
        },

        isOpen(section) {
            return this.openSections[section];
        },

        get totalNumber() {
            return this.count(this.total);
        },

        /**
         * Keeps the contact number to a real phone length while typing: at
         * most 11 digits (grouped like 0917 123 4567), or + and at most 15
         * digits for a foreign number. The server checks the same rule.
         */
        formatContact() {
            this.visitorContact = formatContactValue(this.visitorContact, true);
        },

        stepTotal(delta) {
            this.total = String(Math.min(MAX_COUNT, Math.max(1, (this.totalNumber ?? 0) + delta)));
        },

        // ----- Group Breakdown rows -----

        bucketLabel(bucket) {
            return config.residenceLabels?.[bucket] ?? '';
        },

        isNamedBucket(bucket) {
            return NAMED_BUCKETS.includes(bucket);
        },

        /** The row's heading: the province/country, or the residence group. */
        rowLabel(row) {
            if (!this.isNamedBucket(row.bucket)) return this.bucketLabel(row.bucket);
            return row.name || (row.bucket === 'foreign' ? 'Country not specified' : 'Province not specified');
        },

        rowTotal(row) {
            return effectiveRowTotal(row, this.origins, this.total);
        },

        /** The one-tap "are they all male / female?" offer for a card, or null. */
        suggestion(row) {
            return remainderSuggestion(this.total, this.origins, row);
        },

        /** Fills the blank Male or Female box only when the visitor taps the offer. */
        applySuggestion(row) {
            const offer = this.suggestion(row);
            if (offer) row[offer.part] = String(offer.count);
        },

        /** A local group can be added once; named groups once per place. */
        isBucketTaken(bucket) {
            return !this.isNamedBucket(bucket) && this.origins.some((row) => row.bucket === bucket);
        },

        chosenNames(bucket) {
            return this.origins.filter((row) => row.bucket === bucket && row.name).map((row) => row.name);
        },

        get pickerOptions() {
            const options = this.picker.bucket === 'foreign' ? config.originOptions?.countries : config.originOptions?.provinces;
            return filterOptions(options ?? { pinned: [], all: [] }, this.picker.query, this.chosenNames(this.picker.bucket));
        },

        /** Typing the home province under Other Province explains where it belongs instead. */
        get pickerHomeProvinceHint() {
            return this.picker.bucket === 'other_prov' && searchKey(this.picker.query).includes('davao oriental');
        },

        openPicker() {
            this.picker = { open: true, bucket: null, query: '' };
        },

        closePicker() {
            this.picker = { open: false, bucket: null, query: '' };
        },

        chooseBucket(bucket) {
            if (this.isBucketTaken(bucket)) return;
            if (this.isNamedBucket(bucket)) {
                this.picker = { open: true, bucket, query: '' };
                this.$nextTick(() => document.getElementById('origin-search')?.focus());
                return;
            }
            this.addRow(bucket, null);
        },

        chooseName(name) {
            if (this.chosenNames(this.picker.bucket).includes(name)) return;
            this.addRow(this.picker.bucket, name);
        },

        addRow(bucket, name) {
            const [row] = withRowIds([{ bucket, name, male: '', female: '', total: '', totalOnly: false }]);
            this.origins.push(row);
            this.closePicker();
            this.$nextTick(() => document.getElementById(`origin-row-${row.id}-male`)?.focus());
        },

        /** A removed row's visitors go back to Not Specified. */
        removeRow(id) {
            this.origins = this.origins.filter((row) => row.id !== id);
        },

        stepRow(row, part, delta) {
            row[part] = stepCount(row[part], delta);
        },

        /**
         * Switches an older record's total-only row between the Male /
         * Female split and its saved total (new rows are never total-only).
         * Neither side's values are cleared, so switching back restores
         * them; only the active side is sent.
         */
        toggleTotalOnly(row) {
            if (!row.totalOnly && this.count(row.total) === null) {
                const intKnown = rowTotal(row);
                if (intKnown !== null) row.total = String(intKnown);
            }
            row.totalOnly = !row.totalOnly;
        },

        // ----- Live status and summary -----

        get assignment() {
            return assignmentStatus(this.total, this.origins, (row) => this.rowLabel(row));
        },

        get genderUnknown() {
            return genderUnknownCount(this.origins, this.total);
        },

        get bucketSums() {
            return bucketSums(this.origins, this.total);
        },

        get sexSummary() {
            const sums = sexSums(this.origins);
            if (sums.male === null && sums.female === null) return 'Not specified';
            return `${sums.male ?? 0} / ${sums.female ?? 0}`;
        },

        /** One line per origin for the Registration Summary. */
        rowSummary(row) {
            const total = this.rowTotal(row);
            if (total === null) return 'Count not specified';
            if (row.totalOnly) return `${total} · gender not specified`;
            const male = this.count(row.male);
            const female = this.count(row.female);
            return `${total} · ${male ?? '?'} M / ${female ?? '?'} F`;
        },

        /** Problems that block saving — the same rules the server enforces. */
        get problems() {
            const problems = [];
            const total = this.totalNumber;

            if (total === null || total < 1) problems.push('Enter Total Visitors: everyone in the group, at least 1.');
            else if (total > MAX_COUNT) problems.push(`The total can't be more than ${MAX_COUNT}.`);

            if (!config.isPublic && !this.date) {
                problems.push('Enter the visit date.');
            }
            if (config.reasonRequired && !this.reason.trim()) problems.push('Give a reason for correcting the tourist\'s submission.');

            return [...new Set(problems)];
        },

        /** Problems to show: an untouched, blank total is not reported as an error yet. */
        get visibleProblems() {
            const isTotalBlank = this.totalNumber === null;
            return this.problems.filter((problem) => !(isTotalBlank && problem.startsWith('Enter Total Visitors')));
        },

        payload() {
            const body = {
                visitType: this.visitType,
                totalVisitors: this.totalNumber,
                origins: originsPayload(this.origins, this.totalNumber),
            };

            if (config.isPublic) {
                // No date: the server records the check-in for today.
                body.visitorName = this.leadVisitorName.trim() || null;
                body.visitorContact = this.visitorContact.trim() || null;
                body.website = this.website;
                body.submissionKey = this.submissionKey;
            } else {
                body.date = this.date;
                body.visitorName = this.leadVisitorName;
                body.visitorContact = this.visitorContact.trim() || null;

                if (config.isEdit) body.reason = this.reason.trim() || null;
                else body.submissionKey = this.submissionKey;
            }

            return body;
        },

        toast(message, tone) {
            window.dispatchEvent(new CustomEvent('itour:toast', { detail: { message, tone } }));
        },

        /** Staff mode shows a toast; public mode (no toast host) shows the message inline. */
        notify(message, tone) {
            if (config.isPublic) {
                this.serverError = tone === 'danger' ? message : '';
            } else {
                this.toast(message, tone);
            }
        },

        reset() {
            Object.assign(this, structuredClone(config.initial));
            this.origins = withRowIds(structuredClone(config.initial.origins ?? [])).map(markOlderTotalOnly);
            this.openSections = { residence: true };
            this.closePicker();
            if (!config.isPublic) this.date = config.resetDate ?? config.defaultDate;
            this.submissionKey = newSubmissionKey();
        },

        /** Public mode: back to an empty form for the next group, with a new submission key. */
        registerAnother() {
            this.reset();
            this.submitted = false;
            this.savedOffline = false;
            this.submitting = false;
            this.serverError = '';
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        async submit() {
            if (this.submitting || this.submitted) return;
            if (this.problems.length) {
                this.notify(this.problems[0], 'danger');
                return;
            }

            const failure = config.isPublic ? "Couldn't submit your registration. Please try again." : "Couldn't save this arrival — please try again.";
            this.serverError = '';
            this.submitting = true;

            try {
                const response = await fetchWithTimeout(config.actionUrl, {
                    method: config.method,
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                        // Tells the server this form is open, so it may send it on to Arrival Records.
                        ...(config.isPublic ? {} : { 'X-Itour-Record-Form': '1' }),
                    },
                    body: JSON.stringify(this.payload()),
                }, ARRIVAL_SUBMIT_TIMEOUT_MS);
                const body = await response.json().catch(() => ({}));

                if (!response.ok) {
                    // 419 / 429 / 5xx get iTOUR's own wording, never the raw server text.
                    this.notify(arrivalErrorMessage(response.status, body, { isPublic: config.isPublic, isEdit: config.isEdit, fallback: failure }), 'danger');
                    return;
                }

                // Staff: open Arrival Records, where the saved record is listed
                // first and the result shows as a toast.
                if (!config.isPublic && body.redirect) {
                    window.location.assign(body.redirect);
                    return;
                }

                if (config.isPublic) {
                    const total = this.totalNumber;
                    this.successSummary = `${total} ${total === 1 ? 'person' : 'people'} · ${this.visitType === 'Overnight' ? 'Overnight' : 'Day Tour'}`;
                    this.submitted = true;
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                    return;
                }

                this.toast(body.message || 'Arrival recorded.', body.duplicate ? 'neutral' : 'success');
                this.reset();
            } catch (error) {
                // No signal (not just a slow link): a public check-in is kept on
                // the device and sent automatically when the connection returns.
                const blnNoSignal = !navigator.onLine || !isRequestTimeout(error);

                // Staff: a new Record Arrival is kept the same way (an edit is not).
                const blnCanSaveOffline = config.isPublic || !config.isEdit;
                const objQueueOptions = config.isPublic ? {} : { staff: true, tokenUrl: window.location.pathname };

                if (!config.isPublic && blnCanSaveOffline && blnNoSignal && await queueCheckin(config.actionUrl, this.payload(), objQueueOptions)) {
                    this.toast('No signal. Arrival saved on this device — it will be sent when you are back online.', 'neutral');
                    this.reset();
                    return;
                }

                if (config.isPublic && blnNoSignal && await queueCheckin(config.actionUrl, this.payload())) {
                    const total = this.totalNumber;
                    this.successSummary = `${total} ${total === 1 ? 'person' : 'people'} · ${this.visitType === 'Overnight' ? 'Overnight' : 'Day Tour'}`;
                    this.savedOffline = true;
                    this.submitted = true;
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                    return;
                }

                // New arrivals carry a submissionKey, so a retry saves once;
                // an edit has none, so staff check the record before trying again.
                this.notify(arrivalConnectionMessage(isRequestTimeout(error), { isPublic: config.isPublic, isEdit: config.isEdit }), 'danger');
            } finally {
                // After a public success the submit stays disabled until
                // "Register Another Group", so a second tap can't save twice.
                if (!this.submitted) this.submitting = false;
            }
        },
    };
}

// Started last, after every module-level constant above is initialized:
// Alpine renders the form synchronously on start(), and the component reads
// the module-level row counter.
window.Alpine = Alpine;
Alpine.data('arrivalForm', arrivalForm);
Alpine.start();
