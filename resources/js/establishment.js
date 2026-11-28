import Alpine from 'alpinejs';
import { newSubmissionKey } from './submission_key';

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
const RESIDENCE_KEYS = ['this_mun', 'other_mun', 'other_prov', 'foreign'];
const PHILIPPINE_KEYS = ['this_mun', 'other_mun', 'other_prov'];
const MAX_COUNT = 999;

document.addEventListener('DOMContentLoaded', () => {
    initQrActions();
});

function initQrActions() {
    // The QR page shows two cards (check-in and feedback); each card's own
    // buttons act on that card only.
    document.querySelectorAll('[data-qr-card]').forEach((card) => {
        card.querySelector('[data-qr-card-print]')?.addEventListener('click', () => {
            card.classList.add('qr-print-target');
            window.print();
            card.classList.remove('qr-print-target');
        });

        card.querySelector('[data-qr-card-download]')?.addEventListener('click', (e) => {
            const svg = card.querySelector('svg');
            if (!svg) return;

            const source = new XMLSerializer().serializeToString(svg);
            const blob = new Blob([source], { type: 'image/svg+xml' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = e.currentTarget.dataset.qrFilename || 'qr-code.svg';
            document.body.appendChild(a);
            a.click();
            a.remove();
            URL.revokeObjectURL(url);
        });
    });
}

/**
 * Alpine component backing both arrival forms, aligned with DOT Form DTA-1:
 * a required reported total and an optional place-of-residence grid (Male /
 * Female / Total per category; a group's Total is counted from Male +
 * Female when left blank). A blank box is "not specified" and is sent as
 * null — never as zero. The live summary mirrors the server rule
 * (App\Services\ArrivalRecorder, shared by both forms): a breakdown may be
 * partial but never larger than the reported total. The server stays
 * authoritative. Age groups are no longer asked for.
 *
 * `config` comes from the view: actionUrl, method (POST to record, PUT to
 * edit), isEdit, isPublic, reasonRequired, defaultDate, openSections (which
 * optional sections start open), residenceLabels and the initial values.
 *
 * Staff mode (Record Arrival) sends the visit date, the optional lead
 * visitor name and, when editing, the reason; results show as toasts.
 * Public mode (QR Check-in) has no date field — the server records today's
 * date — and sends the required name and contact number plus the honeypot;
 * errors show inline, and a success shows the success step, the submit
 * staying disabled until "Register Another Group".
 *
 * The residence section collapses; a collapsed section keeps its values and
 * is still saved, and a section with a problem always shows, so nothing
 * blocking is ever hidden.
 */
function arrivalForm(config) {
    return {
        actionUrl,
        date: defaultDate,
        leadVisitorName: '',
        visitorContact: '',
        remarks: '',
        visitType: 'Daytour',
        localOriginScope: '',
        localOriginMunicipality: '',
        localOriginPlace: '',
        foreignCountry: '',
        submitting: false,
        submitted: false,
        serverError: '',
        successSummary: '',
        submissionKey: newSubmissionKey(),
        reason: '',
        openSections: { residence: false, ...config.openSections },
        ...structuredClone(config.initial),

        /** A box's value as a whole number, or null when left blank. */
        count(value) {
            if (value === '' || value === null || value === undefined) return null;
            const number = Number(value);
            return Number.isFinite(number) ? Math.trunc(number) : null;
        },

        /** A section a problem opened stays open after the problem is fixed. */
        init() {
            this.$watch('residenceHasProblem', (hasProblem) => {
                if (hasProblem) this.openSections.residence = true;
            });
        },

        toggleSection(section) {
            this.openSections[section] = !this.openSections[section];
        },

        /** Open when the user opened it, or when it holds a problem that blocks saving. */
        isOpen(section) {
            return this.openSections[section] || (section === 'residence' && this.residenceHasProblem);
        },

        get residenceHasProblem() {
            const total = this.totalNumber;
            const overTotal = total !== null && this.knownResidence !== null && this.knownResidence > total;
            return overTotal || RESIDENCE_KEYS.some((key) => this.hasCategoryError(key));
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

            return [line('Residence', this.knownResidence), line('Sex', sexKnown)];
        },

        /** One completeness line by label, for a section header. */
        completenessLine(label) {
            return this.completeness.find((line) => line.label === label);
        },

        /** Problems that block saving — the same rules the server enforces. */
        get problems() {
            const problems = [];
            const total = this.totalNumber;

            if (total === null || total < 1) problems.push('Enter Total Visitors: everyone in the group, at least 1.');
            else if (total > MAX_COUNT) problems.push(`The total can't be more than ${MAX_COUNT}.`);

            RESIDENCE_KEYS.filter((key) => this.hasCategoryError(key)).forEach((key) => {
                const part = this.residence[key];
                const sexSum = (this.count(part.male) ?? 0) + (this.count(part.female) ?? 0);
                problems.push(`${config.residenceLabels?.[key] ?? 'A residence group'}: Male + Female (${sexSum}) is more than its Total (${this.count(part.total)}). Fix one of the three boxes.`);
            });

            if (total !== null && this.knownResidence !== null && this.knownResidence > total) {
                problems.push(`Where the visitors live adds up to ${this.knownResidence}, more than the ${total} Total Visitors. Lower a number there or raise the total.`);
            }
            if (config.isPublic) {
                if (!this.leadVisitorName.trim()) problems.push('Please enter your full name.');
                if (!this.visitorContact.trim()) problems.push('Please enter your contact number.');
            } else if (!this.date) {
                problems.push('Enter the visit date.');
            }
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
                visitType: this.visitType,
                totalVisitors: this.totalNumber,
                residence,
                originProvince: (this.categoryTotal('other_prov') ?? 0) > 0 ? this.originProvince.trim() || null : null,
                foreignCountry: (this.categoryTotal('foreign') ?? 0) > 0 ? this.foreignCountry.trim() || null : null,
            };

            if (config.isPublic) {
                // No date: the server records the check-in for today.
                body.visitorName = this.leadVisitorName.trim();
                body.visitorContact = this.visitorContact.trim();
                body.website = this.website;
                body.submissionKey = this.submissionKey;
            } else {
                body.date = this.date;
                body.visitorName = this.leadVisitorName;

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
            this.openSections = { residence: false };
            if (!config.isPublic) this.date = config.defaultDate;
            this.submissionKey = newSubmissionKey();
        },

        /** Public mode: back to an empty form for the next group, with a new submission key. */
        registerAnother() {
            this.reset();
            this.submitted = false;
            this.submitting = false;
            this.serverError = '';
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        // Local guests need within/outside Davao Oriental plus the
        // municipality or home province; foreign guests need their home
        // country. Returns the message, or '' when the origin is complete.
        originMissing() {
            if (this.localTotal > 0) {
                if (!this.localOriginScope) return 'Please tell us whether the local guests are from within or outside Davao Oriental.';
                if (!this.originPlace()) {
                    return this.localOriginScope === 'within_province'
                        ? 'Please choose the municipality or city the local guests are from.'
                        : 'Please enter the home province of the local guests.';
                }
            }
            if (this.foreignTotal > 0 && !this.foreignCountry.trim()) {
                return 'Please enter the home country of the foreign guests.';
            }
            return '';
        },

        async submit() {
            if (this.submitting || this.submitted) return;
            if (this.problems.length) {
                this.notify(this.problems[0], 'danger');
                return;
            }

            // Where the group is from is required for every non-empty part of it.
            const originError = this.originMissing();
            if (originError) {
                window.dispatchEvent(new CustomEvent('itour:toast', { detail: { message: originError, tone: 'danger' } }));
                return;
            }

            const failure = config.isPublic ? "Couldn't submit your registration. Please try again." : "Couldn't save this arrival — please try again.";
            this.serverError = '';
            this.submitting = true;

            try {
                const response = await fetch(config.actionUrl, {
                    method: config.method,
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                    },
                    body: JSON.stringify({
                        date: this.date,
                        visitorName: this.leadVisitorName,
                        visitorContact: this.visitorContact,
                        remarks: this.remarks,
                        visitType: this.visitType,
                        localOriginScope: this.localTotal > 0 ? (this.localOriginScope || null) : null,
                        localOriginPlace: this.originPlace(),
                        foreignCountry: this.foreignTotal > 0 ? this.foreignCountry : null,
                        ...this.sums(),
                    }),
                });

                if (!response.ok) {
                    const firstError = body.errors ? Object.values(body.errors)[0]?.[0] : body.message;
                    const message = config.isPublic && response.status === 429
                        ? 'Too many submissions in a short time. Please wait a minute and try again.'
                        : firstError || failure;
                    this.notify(message, 'danger');
                    return;
                }

                if (config.isEdit && body.redirect) {
                    window.location.assign(body.redirect);
                    return;
                }

                window.dispatchEvent(new CustomEvent('itour:toast', { detail: { message: 'Arrival recorded.', tone: 'success' } }));

                this.leadVisitorName = '';
                this.visitorContact = '';
                this.remarks = '';
                this.visitType = 'Daytour';
                this.localOriginScope = '';
                this.localOriginMunicipality = '';
                this.localOriginPlace = '';
                this.foreignCountry = '';
                this.date = defaultDate;
                this.guests = emptyGuestMatrix();
            } catch {
                this.notify(config.isPublic ? "Couldn't submit your registration — please check your connection and try again." : failure, 'danger');
            } finally {
                // After a public success the submit stays disabled until
                // "Register Another Group", so a second tap can't save twice.
                if (!this.submitted) this.submitting = false;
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
