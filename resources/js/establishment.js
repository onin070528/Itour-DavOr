import Alpine from 'alpinejs';
import { newSubmissionKey } from './submission_key';

/**
 * Establishment-specific frontend interactions that don't belong in the
 * shared dashboard.js engine: the Record Arrival page's reactive
 * Alpine.js form (see arrivalForm() below). The QR code page
 * (resources/views/establishment/qr.blade.php) needs no JS — its Download
 * and Print Poster buttons are plain links to the QrCodeController endpoints.
 *
 * Alpine is scoped to this bundle only (not app.js/dashboard.js, which stay
 * on the rest of the app's plain data-attribute JS convention) since Record
 * Arrival is the one page in this codebase built with it.
 */
const RESIDENCE_KEYS = ['this_mun', 'other_mun', 'other_prov', 'foreign'];
const PHILIPPINE_KEYS = ['this_mun', 'other_mun', 'other_prov'];
const AGE_KEYS = ['adults', 'children', 'seniors'];
const MAX_COUNT = 999;

/**
 * Alpine component backing the Record Arrival page and its edit mode
 * (resources/views/establishment/arrivals/record.blade.php), aligned with
 * DOT Form DTA-1: a required reported total, an optional place-of-residence
 * grid (Male / Female / Total per category), and optional iTOUR age groups.
 * A blank box is "not specified" and is sent as null — never as zero. The
 * live summary mirrors the server rule (App\Services\ArrivalRecorder): a
 * breakdown may be partial but never larger than the reported total. The
 * server stays authoritative.
 *
 * `config` comes from the view: actionUrl, method (POST to record, PUT to
 * edit), isEdit, reasonRequired, defaultDate and the initial values.
 */
function arrivalForm(config) {
    return {
        today: config.defaultDate,
        submitting: false,
        submissionKey: newSubmissionKey(),
        reason: '',
        ...structuredClone(config.initial),

        /** A box's value as a whole number, or null when left blank. */
        count(value) {
            if (value === '' || value === null || value === undefined) return null;
            const number = Number(value);
            return Number.isFinite(number) ? Math.trunc(number) : null;
        },

        get totalNumber() {
            return this.count(this.total);
        },

        stepTotal(delta) {
            this.total = String(Math.min(MAX_COUNT, Math.max(1, (this.totalNumber ?? 0) + delta)));
        },

        /** A category's Total, or Male + Female when Total is blank, or null. */
        categoryTotal(key) {
            const part = this.residence[key];
            const total = this.count(part.total);
            if (total !== null) return total;
            const male = this.count(part.male);
            const female = this.count(part.female);
            return male === null && female === null ? null : (male ?? 0) + (female ?? 0);
        },

        residencePlaceholder(key) {
            const part = this.residence[key];
            const male = this.count(part.male);
            const female = this.count(part.female);
            return male === null && female === null ? '' : String((male ?? 0) + (female ?? 0));
        },

        hasCategoryError(key) {
            const part = this.residence[key];
            const total = this.count(part.total);
            return total !== null && (this.count(part.male) ?? 0) + (this.count(part.female) ?? 0) > total;
        },

        /** Sum of the known (non-blank) values, or null when all are blank. */
        knownSum(values) {
            const known = values.filter((value) => value !== null);
            return known.length ? known.reduce((sum, value) => sum + value, 0) : null;
        },

        get knownResidence() {
            return this.knownSum(RESIDENCE_KEYS.map((key) => this.categoryTotal(key)));
        },

        get knownPhilippines() {
            return this.knownSum(PHILIPPINE_KEYS.map((key) => this.categoryTotal(key)));
        },

        get knownForeign() {
            return this.categoryTotal('foreign');
        },

        get knownMale() {
            return this.knownSum(RESIDENCE_KEYS.map((key) => this.count(this.residence[key].male)));
        },

        get knownFemale() {
            return this.knownSum(RESIDENCE_KEYS.map((key) => this.count(this.residence[key].female)));
        },

        get knownAge() {
            return this.knownSum(AGE_KEYS.map((key) => this.count(this.ages[key])));
        },

        get sexSummary() {
            if (this.knownMale === null && this.knownFemale === null) return 'Not specified';
            return `${this.knownMale ?? 0} / ${this.knownFemale ?? 0}`;
        },

        /** One line per breakdown: Complete, N not specified, or over the total. */
        get completeness() {
            const total = this.totalNumber;
            const line = (label, known) => {
                if (total === null || total < 1) return { label, text: '—', tone: 'text-sand-500' };
                if (known === null) return { label, text: 'Not specified', tone: 'text-sand-500' };
                if (known > total) return { label, text: `${known - total} over the total`, tone: 'text-danger' };
                if (known === total) return { label, text: 'Complete', tone: 'text-success' };
                return { label, text: `${total - known} not specified`, tone: 'text-warning' };
            };
            const sexKnown = this.knownMale === null && this.knownFemale === null ? null : (this.knownMale ?? 0) + (this.knownFemale ?? 0);

            return [line('Residence', this.knownResidence), line('Sex', sexKnown), line('Age group', this.knownAge)];
        },

        /** Problems that block saving — the same rules the server enforces. */
        get problems() {
            const problems = [];
            const total = this.totalNumber;

            if (total === null || total < 1) problems.push('Enter the total number of visitors (at least 1).');
            else if (total > MAX_COUNT) problems.push(`The total can't be more than ${MAX_COUNT}.`);

            RESIDENCE_KEYS.filter((key) => this.hasCategoryError(key)).forEach(() => problems.push("A residence category's Male + Female is more than its Total."));

            if (total !== null && this.knownResidence !== null && this.knownResidence > total) {
                problems.push(`Place of residence adds up to ${this.knownResidence}, more than the total of ${total}.`);
            }
            if (total !== null && this.knownAge !== null && this.knownAge > total) {
                problems.push(`Age groups add up to ${this.knownAge}, more than the total of ${total}.`);
            }
            if (!this.date) problems.push('Enter the visit date.');
            if (config.reasonRequired && !this.reason.trim()) problems.push('Give a reason for correcting the tourist\'s submission.');

            return [...new Set(problems)];
        },

        payload() {
            const residence = {};
            RESIDENCE_KEYS.forEach((key) => {
                residence[key] = {
                    male: this.count(this.residence[key].male),
                    female: this.count(this.residence[key].female),
                    total: this.count(this.residence[key].total),
                };
            });

            const body = {
                date: this.date,
                visitorName: this.leadVisitorName,
                visitType: this.visitType,
                totalVisitors: this.totalNumber,
                residence,
                adults: this.count(this.ages.adults),
                children: this.count(this.ages.children),
                seniors: this.count(this.ages.seniors),
                originProvince: (this.categoryTotal('other_prov') ?? 0) > 0 ? this.originProvince.trim() || null : null,
                foreignCountry: (this.categoryTotal('foreign') ?? 0) > 0 ? this.foreignCountry.trim() || null : null,
            };

            if (config.isEdit) body.reason = this.reason.trim() || null;
            else body.submissionKey = this.submissionKey;

            return body;
        },

        toast(message, tone) {
            window.dispatchEvent(new CustomEvent('itour:toast', { detail: { message, tone } }));
        },

        reset() {
            Object.assign(this, structuredClone(config.initial));
            this.date = config.defaultDate;
            this.submissionKey = newSubmissionKey();
        },

        async submit() {
            if (this.submitting) return;
            if (this.problems.length) {
                this.toast(this.problems[0], 'danger');
                return;
            }

            this.submitting = true;

            try {
                const response = await fetch(config.actionUrl, {
                    method: config.method,
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                    },
                    body: JSON.stringify(this.payload()),
                });
                const body = await response.json().catch(() => ({}));

                if (!response.ok) {
                    const firstError = body.errors ? Object.values(body.errors)[0]?.[0] : body.message;
                    this.toast(firstError || "Couldn't save this arrival — please try again.", 'danger');
                    return;
                }

                if (config.isEdit && body.redirect) {
                    window.location.assign(body.redirect);
                    return;
                }

                this.toast(body.message || 'Arrival recorded.', body.duplicate ? 'neutral' : 'success');
                this.reset();
            } catch {
                this.toast("Couldn't save this arrival — please try again.", 'danger');
            } finally {
                this.submitting = false;
            }
        },
    };
}

// Started last, after every module-level constant above is initialized:
// Alpine renders the form synchronously on start(), and the component's
// getters read RESIDENCE_KEYS & co.
window.Alpine = Alpine;
Alpine.data('arrivalForm', arrivalForm);
Alpine.start();
