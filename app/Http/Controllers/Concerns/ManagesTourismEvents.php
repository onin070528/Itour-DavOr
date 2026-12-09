<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: The festival and event pages shared by the PTO and LGU
 * dashboards — list, view, create, and edit. Each role's controller adds
 * its own workflow actions (PTO: publish, return, archive, restore,
 * delete; LGU: submit and withdraw).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Concerns;

use App\Http\Requests\SaveTourismEventRequest;
use App\Models\Municipality;
use App\Models\TourismEvent;
use App\Services\TourismEventService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Every query goes through TourismEvent::scopeVisibleTo(), so an LGU only
 * ever lists its own municipality's events; single-event pages and saves
 * are authorized by App\Policies\TourismEventPolicy (role and municipality,
 * never a request value).
 */
trait ManagesTourismEvents
{
    /** Events per page on the dashboard list. */
    private const EVENTS_PER_PAGE = 20;

    /** The longest search keyword the list accepts. */
    private const MAX_EVENT_KEYWORD_LENGTH = 100;

    /**
     * Render one of this role's event pages with its dashboard chrome.
     *
     * @param  array<string, mixed>  $arrData
     */
    abstract protected function renderEventPage(Request $objRequest, string $strView, string $strPageTitle, array $arrData = []): View;

    /** The route name prefix of this role's event pages, e.g. 'pto.events'. */
    abstract protected function eventRoutePrefix(): string;

    /**
     * The event list with search, municipality (PTO only), status, and
     * date filters. Unknown filter values are ignored.
     */
    public function index(Request $objRequest): View
    {
        $objUser = $objRequest->user();
        abort_unless($objUser->can('viewAny', TourismEvent::class), 403);

        $arrFilters = $this->_eventFilters($objRequest);
        $fnLikePattern = fn (string $strKeyword) => '%'.addcslashes(Str::lower($strKeyword), '\\%_').'%';

        $objEvents = TourismEvent::query()
            ->visibleTo($objUser)
            ->with('municipality')
            ->when($arrFilters['q'] !== '', fn ($objQuery) => $objQuery->where(fn ($objMatch) => $objMatch
                ->whereRaw("LOWER(evt_title) LIKE ? ESCAPE '\\'", [$fnLikePattern($arrFilters['q'])])
                ->orWhereRaw("LOWER(evt_venue) LIKE ? ESCAPE '\\'", [$fnLikePattern($arrFilters['q'])])))
            ->when($arrFilters['municipality'] !== null, fn ($objQuery) => $objQuery->where('mun_id', $arrFilters['municipality']))
            ->when($arrFilters['status'] !== '', fn ($objQuery) => $objQuery->where('evt_status', $arrFilters['status']))
            ->when($arrFilters['when'] === 'upcoming', fn ($objQuery) => $objQuery->whereDate('evt_end_date', '>=', today()))
            ->when($arrFilters['when'] === 'past', fn ($objQuery) => $objQuery->whereDate('evt_end_date', '<', today()))
            ->orderByDesc('evt_start_date')
            ->orderByDesc('evt_id')
            ->paginate(self::EVENTS_PER_PAGE)
            ->withQueryString();

        return $this->renderEventPage($objRequest, $this->eventRoutePrefix().'.index', 'Events', [
            'events' => $objEvents,
            'filters' => $arrFilters,
            'municipalities' => $objUser->isPto() ? Municipality::query()->orderBy('mun_name')->get() : null,
            'routePrefix' => $this->eventRoutePrefix(),
        ]);
    }

    public function create(Request $objRequest): View
    {
        abort_unless($objRequest->user()->can('create', TourismEvent::class), 403);

        return $this->_eventForm($objRequest, new TourismEvent(['evt_photo_status' => 'own']));
    }

    /**
     * Saves a new event, then runs the chosen form action (save as draft,
     * save and submit for review, or save and publish) in the same request
     * through TourismEventService::saveAndContinue().
     */
    public function store(SaveTourismEventRequest $objRequest, TourismEventService $objEvents): RedirectResponse
    {
        $arrData = $objRequest->validated();
        $strNextStep = $arrData['after_save'] ?? TourismEventService::NEXT_STEP_DRAFT;

        try {
            $arrResult = $objEvents->saveAndContinue($objRequest->user(), null, $arrData, $objRequest->file('image'), $strNextStep);
        } catch (Throwable $errSave) {
            Log::error('Failed to create an event.', ['exception' => $errSave]);

            return back()->withInput()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
        }

        return $this->_afterSaveRedirect($arrResult['event'], $strNextStep, $arrResult['stepError'], true, TourismEvent::STATUS_DRAFT);
    }

    public function show(Request $objRequest, TourismEvent $event): View
    {
        abort_unless($objRequest->user()->can('view', $event), 403);

        return $this->renderEventPage($objRequest, $this->eventRoutePrefix().'.show', $event->evt_title, [
            'event' => $event->load(['municipality', 'createdBy', 'updatedBy']),
            'routePrefix' => $this->eventRoutePrefix(),
        ]);
    }

    /**
     * The edit form, or back to the event with a notice when its status no
     * longer allows this role to edit it.
     */
    public function edit(Request $objRequest, TourismEvent $event): View|RedirectResponse
    {
        $objUser = $objRequest->user();
        abort_unless($objUser->can('update', $event), 403);

        $blnIsEditable = $objUser->isPto() ? $event->isEditableByPto() : $event->isEditableByLgu();

        if (! $blnIsEditable) {
            return redirect()
                ->route($this->eventRoutePrefix().'.show', $event)
                ->with('toast', $objUser->isPto() ? 'Restore this event to Draft before editing it.' : 'Only Draft and For Correction events can be edited.')
                ->with('toast_tone', 'danger');
        }

        return $this->_eventForm($objRequest, $event);
    }

    /**
     * Saves the changes, then runs the chosen form action in the same
     * request (see store()).
     */
    public function update(SaveTourismEventRequest $objRequest, TourismEvent $event, TourismEventService $objEvents): RedirectResponse
    {
        $arrData = $objRequest->validated();
        $strNextStep = $arrData['after_save'] ?? TourismEventService::NEXT_STEP_DRAFT;
        $strStatusBefore = $event->evt_status;

        try {
            $arrResult = $objEvents->saveAndContinue($objRequest->user(), $event, $arrData, $objRequest->file('image'), $strNextStep);
        } catch (ValidationException $errStatus) {
            return redirect()
                ->route($this->eventRoutePrefix().'.show', $event)
                ->with('toast', $errStatus->validator->errors()->first())
                ->with('toast_tone', 'danger');
        } catch (Throwable $errSave) {
            Log::error('Failed to update an event.', ['exception' => $errSave, 'evt_id' => $event->evt_id]);

            return back()->withInput()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
        }

        return $this->_afterSaveRedirect($arrResult['event'], $strNextStep, $arrResult['stepError'], false, $strStatusBefore);
    }

    /**
     * Runs one workflow step and returns to the event with its success
     * message, or with the service's friendly refusal.
     */
    protected function runEventStep(TourismEvent $objEvent, callable $fnStep, string $strSuccessMessage): RedirectResponse
    {
        try {
            $fnStep();
        } catch (ValidationException $errStep) {
            return back()->with('toast', $errStep->validator->errors()->first())->with('toast_tone', 'danger');
        }

        return redirect()->route($this->eventRoutePrefix().'.show', $objEvent)->with('toast', $strSuccessMessage);
    }

    /**
     * Back to the event page with the toast for what the form action did.
     * When the save worked but the workflow step was refused, the toast
     * says so (the changes are kept).
     */
    private function _afterSaveRedirect(TourismEvent $objEvent, string $strNextStep, ?string $strStepError, bool $blnIsNew, string $strStatusBefore): RedirectResponse
    {
        $objRedirect = redirect()->route($this->eventRoutePrefix().'.show', $objEvent);
        $strTitle = $objEvent->evt_title;

        if ($strStepError !== null) {
            return $objRedirect->with('toast', "{$strTitle} was saved, but the next step did not run. {$strStepError}")->with('toast_tone', 'danger');
        }

        switch ($strNextStep) {
            case TourismEventService::NEXT_STEP_PUBLISH:
                $strMessage = "{$strTitle} was saved and published. It appears on Explore until it ends.";
                break;
            case TourismEventService::NEXT_STEP_SUBMIT:
                $strMessage = $strStatusBefore === TourismEvent::STATUS_FOR_CORRECTION
                    ? "{$strTitle} was saved and resubmitted for PTO review. It is not public until the PTO publishes it."
                    : "{$strTitle} was saved and submitted for PTO review. It is not public until the PTO publishes it.";
                break;
            default:
                $strMessage = $blnIsNew
                    ? "{$strTitle} was saved as a draft. It is not public until it is published."
                    : "{$strTitle} was saved.";
                break;
        }

        return $objRedirect->with('toast', $strMessage);
    }

    private function _eventForm(Request $objRequest, TourismEvent $objEvent): View
    {
        $blnIsNew = ! $objEvent->exists;
        $objUser = $objRequest->user();

        return $this->renderEventPage($objRequest, $this->eventRoutePrefix().'.form', $blnIsNew ? 'Add event' : 'Edit event', [
            'event' => $objEvent,
            'isNew' => $blnIsNew,
            'municipalities' => $objUser->isPto() ? Municipality::query()->orderBy('mun_name')->get() : null,
            'routePrefix' => $this->eventRoutePrefix(),
            'maxImageKb' => SaveTourismEventRequest::MAX_IMAGE_KB,
            // Summary comment: only the actions this role may take from the event's current status.
            'formActions' => app(TourismEventService::class)->formActionsFor($objUser, $blnIsNew ? null : $objEvent),
            'isPtoWorkflow' => $objUser->isPto() && ($blnIsNew || $objEvent->isCreatedByPto()),
        ]);
    }

    /**
     * The list filters, each limited to known values. The municipality
     * filter applies to the PTO only (an LGU list is already scoped).
     *
     * @return array{q: string, municipality: ?int, status: string, when: string}
     */
    private function _eventFilters(Request $objRequest): array
    {
        $mixKeyword = $objRequest->query('q');
        $mixMunicipality = $objRequest->query('municipality');
        $mixStatus = $objRequest->query('status');
        $mixWhen = $objRequest->query('when');
        $blnHasMunicipality = $objRequest->user()->isPto() && is_string($mixMunicipality) && ctype_digit($mixMunicipality);

        return [
            'q' => is_string($mixKeyword) ? Str::limit(trim($mixKeyword), self::MAX_EVENT_KEYWORD_LENGTH, '') : '',
            'municipality' => $blnHasMunicipality ? (int) $mixMunicipality : null,
            'status' => in_array($mixStatus, TourismEvent::STATUSES, true) ? $mixStatus : '',
            'when' => in_array($mixWhen, ['upcoming', 'past'], true) ? $mixWhen : '',
        ];
    }
}
