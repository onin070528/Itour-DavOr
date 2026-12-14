<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — each role's Audit Logs show only the event types and
 * actions relevant to it (SecurityLog::EVENT_TYPES_FOR_ROLE,
 * OperationLog::ACTIONS_FOR_ROLE), in the table, the summary cards, and
 * the CSV export alike.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\Municipality;
use App\Models\OperationLog;
use App\Models\SecurityLog;
use App\Models\User;
use App\Support\AuditLogQuery;

function relevantEventsMunicipality(): Municipality
{
    return Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati']);
}

test('PTO hides routine sign-ins by default and shows them with the toggle', function () {
    $pto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $routine = collect(SecurityLog::ROUTINE_EVENT_TYPES)->map(fn (string $type) => SecurityLog::factory()->create(['sec_event_type' => $type]));
    $failed = SecurityLog::factory()->create(['sec_event_type' => 'login_failed']);
    $denied = SecurityLog::factory()->create(['sec_event_type' => 'access_denied']);
    $suspended = SecurityLog::factory()->create(['sec_event_type' => 'account_suspended']);
    $password = SecurityLog::factory()->create(['sec_event_type' => 'password_reset_requested']);

    $defaultIds = AuditLogQuery::securityLogs($pto, [])->pluck('sec_id');
    expect($defaultIds)->toContain($failed->sec_id, $denied->sec_id, $suspended->sec_id, $password->sec_id);
    expect($defaultIds)->not->toContain(...$routine->pluck('sec_id')->all());

    $toggledIds = AuditLogQuery::securityLogs($pto, ['include_routine' => '1'])->pluck('sec_id');
    expect($toggledIds)->toContain(...$routine->pluck('sec_id')->all());
    expect($toggledIds)->toHaveCount(8);
});

test('PTO summary cards count the same filtered events as the table', function () {
    $pto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    SecurityLog::factory()->count(3)->create(['sec_event_type' => 'login_success']);
    SecurityLog::factory()->create(['sec_event_type' => 'login_failed']);
    SecurityLog::factory()->create(['sec_event_type' => 'access_denied']);

    expect(AuditLogQuery::securitySummary($pto, [])['total'])->toBe(2);
    expect(AuditLogQuery::securitySummary($pto, ['include_routine' => '1'])['total'])->toBe(5);

    test()->actingAs($pto)->get(route('pto.auditLogs'))
        ->assertOk()
        ->assertSee('Include routine sign-ins')
        ->assertDontSee('<option value="login_success"', false);
    test()->actingAs($pto)->get(route('pto.auditLogs', ['include_routine' => 1]))
        ->assertOk()
        ->assertSee('<option value="login_success"', false);
});

test('LGU sees access denials and account changes, never establishment sign-ins', function () {
    $mati = relevantEventsMunicipality();
    $lgu = User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $mati->mun_id]);
    $establishment = User::factory()->create(['usr_role' => UserRole::Establishment, 'mun_id' => $mati->mun_id]);

    $login = SecurityLog::factory()->create(['sec_event_type' => 'login_success', 'usr_id' => $establishment->usr_id]);
    $logout = SecurityLog::factory()->create(['sec_event_type' => 'logout', 'usr_id' => $establishment->usr_id]);
    $failed = SecurityLog::factory()->create(['sec_event_type' => 'login_failed', 'usr_id' => $establishment->usr_id]);
    $denied = SecurityLog::factory()->create(['sec_event_type' => 'access_denied', 'usr_id' => $lgu->usr_id, 'mun_id' => $mati->mun_id]);
    $created = SecurityLog::factory()->create(['sec_event_type' => 'account_created', 'usr_id' => $lgu->usr_id, 'sec_target_user_id' => $establishment->usr_id]);

    // The PTO-only toggle is ignored for an LGU, even when sent by hand.
    $ids = AuditLogQuery::securityLogs($lgu, ['include_routine' => '1'])->pluck('sec_id');
    expect($ids)->toContain($denied->sec_id, $created->sec_id);
    expect($ids)->not->toContain($login->sec_id, $logout->sec_id, $failed->sec_id);

    $summary = AuditLogQuery::securitySummary($lgu, ['include_routine' => '1']);
    expect($summary['total'])->toBe(2);
    expect($summary['access_denied'])->toBe(1);
    expect($summary['account_changes'])->toBe(1);

    test()->actingAs($lgu)->get(route('lgu.auditLogs', ['tab' => 'security']))
        ->assertOk()
        ->assertSee('Account changes')
        ->assertDontSee('Include routine sign-ins');
});

test('LGU operation logs leave out exports and system purges', function () {
    $mati = relevantEventsMunicipality();
    $lgu = User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $mati->mun_id]);

    $submit = OperationLog::factory()->create(['mun_id' => $mati->mun_id, 'opl_action' => 'submit']);
    $return = OperationLog::factory()->create(['mun_id' => $mati->mun_id, 'opl_action' => 'return']);
    $approve = OperationLog::factory()->create(['mun_id' => $mati->mun_id, 'opl_action' => 'approve']);
    $export = OperationLog::factory()->create(['mun_id' => $mati->mun_id, 'opl_action' => 'export_report']);
    $purge = OperationLog::factory()->create(['mun_id' => $mati->mun_id, 'opl_action' => 'purge']);

    $ids = AuditLogQuery::operationLogs($lgu, [])->pluck('opl_id');
    expect($ids)->toContain($submit->opl_id, $return->opl_id, $approve->opl_id);
    expect($ids)->not->toContain($export->opl_id, $purge->opl_id);
    expect(AuditLogQuery::operationSummary($lgu)['total'])->toBe(3);

    // A hand-typed action filter cannot reach a hidden action.
    expect(AuditLogQuery::operationLogs($lgu, ['action' => 'export_report'])->total())->toBe(0);
});

test('the LGU and Establishment pages open on the Operation tab', function () {
    $mati = relevantEventsMunicipality();
    $lgu = User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $mati->mun_id]);
    $establishment = User::factory()->create(['usr_role' => UserRole::Establishment]);
    $pto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    test()->actingAs($lgu)->get(route('lgu.auditLogs'))->assertOk()->assertSee('name="action"', false);
    test()->actingAs($establishment)->get(route('establishment.activityLog'))->assertOk()->assertSee('name="action"', false);
    test()->actingAs($pto)->get(route('pto.auditLogs'))->assertOk()->assertSee('name="event_type"', false);
});

test('Establishment activity shows only changes to its own records', function () {
    $mati = relevantEventsMunicipality();
    $listing = makeAuditLogEstablishmentListing($mati->mun_id, 'City of Mati', 'Relevant Inn');
    $owner = User::factory()->create(['usr_role' => UserRole::Establishment, 'mun_id' => $mati->mun_id, 'lst_id' => $listing->lst_id]);

    $update = OperationLog::factory()->create(['lst_id' => $listing->lst_id, 'opl_action' => 'update']);
    $publish = OperationLog::factory()->create(['lst_id' => $listing->lst_id, 'opl_action' => 'publish']);
    $export = OperationLog::factory()->create(['lst_id' => $listing->lst_id, 'opl_action' => 'export_report']);
    $purge = OperationLog::factory()->create(['lst_id' => $listing->lst_id, 'opl_action' => 'purge']);

    $ids = AuditLogQuery::operationLogs($owner, [])->pluck('opl_id');
    expect($ids)->toContain($update->opl_id, $publish->opl_id);
    expect($ids)->not->toContain($export->opl_id, $purge->opl_id);

    // Its own login history keeps every event of its own account.
    $login = SecurityLog::factory()->create(['sec_event_type' => 'login_success', 'usr_id' => $owner->usr_id]);
    expect(AuditLogQuery::securityLogs($owner, [])->pluck('sec_id')->all())->toBe([$login->sec_id]);
});

test('the CSV export applies the same role filter and routine toggle as the page', function () {
    $mati = relevantEventsMunicipality();
    $pto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $lgu = User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $mati->mun_id]);
    $establishment = User::factory()->create(['usr_role' => UserRole::Establishment, 'mun_id' => $mati->mun_id]);

    SecurityLog::factory()->create(['sec_event_type' => 'login_success', 'sec_attempted_email' => 'routine-marker@example.test', 'usr_id' => $establishment->usr_id]);
    SecurityLog::factory()->create(['sec_event_type' => 'access_denied', 'sec_attempted_email' => 'denied-marker@example.test', 'usr_id' => $establishment->usr_id]);
    OperationLog::factory()->create(['mun_id' => $mati->mun_id, 'opl_action' => 'export_report', 'opl_reason' => 'export-marker']);
    OperationLog::factory()->create(['mun_id' => $mati->mun_id, 'opl_action' => 'submit', 'opl_reason' => 'submit-marker']);

    $ptoDefault = test()->actingAs($pto)->get(route('pto.auditLogs.export', ['tab' => 'security']))->streamedContent();
    expect($ptoDefault)->toContain('denied-marker@example.test')->not->toContain('routine-marker@example.test');

    $ptoRoutine = test()->actingAs($pto)->get(route('pto.auditLogs.export', ['tab' => 'security', 'include_routine' => 1]))->streamedContent();
    expect($ptoRoutine)->toContain('routine-marker@example.test');

    $lguSecurity = test()->actingAs($lgu)->get(route('lgu.auditLogs.export', ['tab' => 'security', 'include_routine' => 1]))->streamedContent();
    expect($lguSecurity)->toContain('denied-marker@example.test')->not->toContain('routine-marker@example.test');

    $lguOperation = test()->actingAs($lgu)->get(route('lgu.auditLogs.export', ['tab' => 'operation']))->streamedContent();
    expect($lguOperation)->toContain('submit-marker')->not->toContain('export-marker');
});
