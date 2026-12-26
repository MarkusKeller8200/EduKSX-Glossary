<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountDeletionController;
use App\Http\Controllers\Admin\CandidateAdminController;
use App\Http\Controllers\Admin\CurationController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DevBackupController;
use App\Http\Controllers\Admin\DuplicateController;
use App\Http\Controllers\Admin\ExcelController;
use App\Http\Controllers\Admin\IdentRequestController;
use App\Http\Controllers\Admin\ListController;
use App\Http\Controllers\Admin\MasterSyncController;
use App\Http\Controllers\Admin\OrganizationAdminController;
use App\Http\Controllers\Admin\ProposalController as AdminProposalController;
use App\Http\Controllers\Admin\RevisionCompareController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\RoleRequestController;
use App\Http\Controllers\Admin\SearchMissController as AdminSearchMissController;
use App\Http\Controllers\Admin\ServiceAccountController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SourceCheckController;
use App\Http\Controllers\Admin\StatisticsController;
use App\Http\Controllers\Admin\SyncController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\Admin\TermController;
use App\Http\Controllers\Admin\TrashController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\DokuLoginController;
use App\Http\Controllers\Auth\IdentController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\RestingAccountController;
use App\Http\Controllers\Auth\SecondFactorSetupController;
use App\Http\Controllers\Auth\SsoController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\Auth\TwoFactorResetController;
use App\Http\Controllers\CandidateController;
use App\Http\Controllers\CspReportController;
use App\Http\Controllers\EmailChangeController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\OrganizationDisplayController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PersonalDisplayController;
use App\Http\Controllers\PrivacyController;
use App\Http\Controllers\ProposalController;
use App\Http\Controllers\PublicTextCheckController;
use App\Http\Controllers\SearchEngineController;
use App\Http\Controllers\SearchMissController;
use App\Http\Controllers\TermFeedbackController;
use App\Http\Middleware\AllowCandidateOrigins;
use App\Http\Middleware\RequireTwoFactor;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

// Öffentlich: nur lesen (PUB-01)
Route::get('/', [PageController::class, 'home'])->name('home');
// Suchmaschinen (#393): robots.txt und Sitemap je Instanz
Route::get('robots.txt', [SearchEngineController::class, 'robots'])->name('robots');
Route::get('sitemap.xml', [SearchEngineController::class, 'sitemap'])->name('sitemap');
// Suche ohne Treffer melden (X4, #285): ohne Personenbezug, begrenzt
// Metriken für Prometheus: GET /metrics legt eduksx/core an (#698, Token aus der Einstellung «metrics.token»)
Route::post('suche/ohne-treffer', [SearchMissController::class, 'store'])->middleware('throttle:20,1,search-miss')->name('search-miss');
Route::get('versionen', [PageController::class, 'versions'])->name('versions');
Route::get('legals', [PageController::class, 'legals'])->name('legals');
// Sitemap für Menschen (#771, KONZEPT-MODULVORLAGE §4.5): Inhalt entsteht im Browser aus den Menüdaten, je nach Rechten
Route::get('sitemap', [PageController::class, 'siteMap'])->name('site-map');
Route::get('impressum', [PageController::class, 'imprint'])->name('imprint');
Route::get('hilfe', [PageController::class, 'help'])->name('help');
// Anleitung (#671): eigener Reiter der Hilfe, Kapitel als Sprungmarke (#<kapitel>); Bilder aus hilfe/bilder
Route::get('hilfe/anleitung', [PageController::class, 'manual'])->name('help.manual');
Route::get('hilfe/bilder/{datei}', [PageController::class, 'manualImage'])->where('datei', '[a-z0-9-]+\.png')->name('help.image');
// Einbindung für Entwickler (#155, DEC-026)
Route::get('entwickler', [PageController::class, 'developers'])->name('developers');
// Begriff melden aus Browser-Erweiterung und Einbindung (#480, DEC-042): CORS nur für Erweiterungen und eingetragene
// Webseiten, nur JSON (Vorabprüfung des Browsers statt CSRF-Token)
Route::prefix('erweiterung')->middleware([AllowCandidateOrigins::class, 'throttle:60,1,candidates'])->group(function () {
    Route::match(['GET', 'OPTIONS'], 'ich', [CandidateController::class, 'me'])->name('candidates.me');
    Route::match(['POST', 'OPTIONS'], 'kandidaten', [CandidateController::class, 'store'])
        ->withoutMiddleware(PreventRequestForgery::class)->name('candidates.store');
});
// Verstösse gegen die Content Security Policy (#397), ohne CSRF-Token (der Browser schickt sie selbst)
Route::post('csp-bericht', CspReportController::class)->withoutMiddleware(PreventRequestForgery::class)->middleware('throttle:csp-bericht')->name('csp.report');
// Mit KI recherchieren (#481): Anleitung, Markdown und leere Vorlage
Route::get('mit-ki-recherchieren', [PageController::class, 'aiGuide'])->name('ai-guide');
Route::get('mit-ki-recherchieren.md', [PageController::class, 'aiGuideMarkdown'])->name('ai-guide.markdown');
Route::get('mit-ki-recherchieren/vorlage.xlsx', [PageController::class, 'aiTemplate'])->middleware('throttle:20,1,ai-guide.template')->name('ai-guide.template');
Route::get('entwickler/datenmodell.sql', [PageController::class, 'schemaSql'])->middleware('throttle:20,1,developers.schema')->name('developers.schema');
// Datenschutzerklärung (#42); Kenntnisnahme für angemeldete Konten
Route::get('datenschutz', [PrivacyController::class, 'show'])->name('privacy');
Route::middleware('auth')->group(function () {
    Route::get('datenschutz/kenntnisnahme', [PrivacyController::class, 'acknowledge'])->name('privacy.acknowledge');
    Route::post('datenschutz/kenntnisnahme', [PrivacyController::class, 'store'])->name('privacy.store');
});
// Permalink je Begriff (#154, DEC-026): «g» für Glossary
Route::get('g/{code}', [PageController::class, 'permalink'])->where('code', '[0-9A-Za-z]{6}')->name('permalink');
Route::get('begriffe/{slug}', [PageController::class, 'term'])->where('slug', '[a-z0-9-]+')->name('term');
// Einsammeln Stufe 3 (#437): Rückmeldung zum Begriff (P5) und Text prüfen öffentlich (E2, O2)
Route::post('begriffe/{slug}/rueckmeldung', [TermFeedbackController::class, 'store'])->where('slug', '[a-z0-9-]+')->middleware('throttle:10,1,term.feedback')->name('term.feedback');
Route::get('text-pruefen', [PublicTextCheckController::class, 'create'])->name('text-check');
Route::post('text-pruefen', [PublicTextCheckController::class, 'store'])->middleware('throttle:10,1,text-check.store')->name('text-check.store');
// Vorschläge (#113, DEC-024): ab Benutzer (Recht «propose»), nur eigene Vorschläge sichtbar
Route::middleware(['auth', 'can:propose'])->prefix('vorschlaege')->group(function () {
    Route::get('neu', [ProposalController::class, 'create'])->name('proposals.create');
    Route::post('/', [ProposalController::class, 'store'])->middleware('throttle:10,1,proposals.store')->name('proposals.store')
        ->defaults('eduksx.operation', 'createProposal');   // G4 Regel B (#727)
    Route::post('{proposal}/antwort', [ProposalController::class, 'answer'])->whereUuid('proposal')->middleware('throttle:20,1,proposals.answer')->name('proposals.answer');
});
// Eigene Vorschläge ansehen und zurückziehen unabhängig vom Grundrecht «propose» (P9 Auflage 45): Abschalten nimmt
// niemandem die eigenen Daten; der Controller zeigt nur eigene Vorschläge.
Route::middleware(['auth', 'throttle:30,1,proposals.own'])->prefix('vorschlaege')->group(function () {
    Route::get('/', [ProposalController::class, 'index'])->withoutMiddleware('throttle:30,1,proposals.own')->name('proposals');
    Route::get('{proposal}', [ProposalController::class, 'show'])->whereUuid('proposal')->withoutMiddleware('throttle:30,1,proposals.own')->name('proposals.show');
    Route::post('{proposal}/zurueckziehen', [ProposalController::class, 'withdraw'])->whereUuid('proposal')->name('proposals.withdraw')
        ->defaults('eduksx.operation', 'withdrawProposal');
});

// Export veröffentlichter Daten (#111): ab Benutzer, ausserhalb der Administration
Route::get('export', ExportController::class)->middleware(['auth', 'can:export', 'throttle:20,1,export'])->name('export');
Route::post('export', [ExportController::class, 'selection'])->middleware(['auth', 'can:export', 'throttle:30,1,export.selection'])->name('export.selection');

// Meine Darstellung (DEC-020): persönliche Anpassung eines Begriffs, nur für das eigene Konto, ab Benutzer (#114)
Route::middleware(['auth', 'can:personal-display', 'throttle:30,1,term.personal'])->group(function () {
    Route::put('begriffe/{slug}/meine-darstellung', [PersonalDisplayController::class, 'update'])->where('slug', '[a-z0-9-]+')->name('term.personal');
});
// Eigene Darstellung löschen unabhängig vom Grundrecht (P9 Auflage 45): Abschalten nimmt niemandem die eigenen Daten
Route::delete('begriffe/{slug}/meine-darstellung', [PersonalDisplayController::class, 'destroy'])->where('slug', '[a-z0-9-]+')
    ->middleware(['auth', 'throttle:30,1,term.personal.destroy'])->name('term.personal.destroy');

// Organisation (#148, DEC-025): für angemeldete Konten; Regeln im OrganizationService
Route::middleware(['auth', 'throttle:30,1,organization'])->prefix('organisation')->group(function () {
    Route::get('/', [OrganizationController::class, 'show'])->withoutMiddleware('throttle:30,1,organization')->name('organization');
    Route::post('/', [OrganizationController::class, 'store'])->name('organization.store');
    Route::put('/', [OrganizationController::class, 'update'])->name('organization.update');
    Route::put('tenant', [OrganizationController::class, 'tenant'])->name('organization.tenant');
    Route::put('domain', [OrganizationController::class, 'domain'])->name('organization.domain');
    // Vorschlag über die Domain nur nach Opt-in, Beitritt mit Bestätigung (P9 Auflage 43)
    Route::put('domain/vorschlag', [OrganizationController::class, 'domainSuggestion'])->name('organization.domain.suggestion');
    Route::post('loeschen', [OrganizationController::class, 'destroy'])->name('organization.destroy');
    Route::post('austreten', [OrganizationController::class, 'leave'])->name('organization.leave');
    // Vorschlag über die Domain (RO14 SG5) und Melden (SG6)
    Route::post('vorschlag/{organization}', [OrganizationController::class, 'joinSuggestion'])->whereUuid('organization')->name('organization.suggestion.join');
    Route::post('anfragen/{joinRequest}/bestaetigen', [OrganizationController::class, 'confirmJoinRequest'])->whereNumber('joinRequest')->name('organization.request.confirm');
    Route::post('anfragen/{joinRequest}/ablehnen', [OrganizationController::class, 'rejectJoinRequest'])->whereNumber('joinRequest')->name('organization.request.reject');
    Route::post('{organization}/melden', [OrganizationController::class, 'report'])->whereUuid('organization')->middleware('throttle:organization-report')->name('organization.report');
    Route::post('einladungen', [OrganizationController::class, 'invite'])->middleware('throttle:10,1,organization.invite')->name('organization.invite');
    Route::delete('einladungen/{invitation}', [OrganizationController::class, 'revokeInvitation'])->whereNumber('invitation')->name('organization.invitation.destroy');
    Route::post('einladungen/{invitation}/annehmen', [OrganizationController::class, 'accept'])->whereNumber('invitation')->name('organization.invitation.accept');
    Route::post('einladungen/{invitation}/ablehnen', [OrganizationController::class, 'decline'])->whereNumber('invitation')->name('organization.invitation.decline');
    Route::post('mitglieder/{member}/sperren', [OrganizationController::class, 'block'])->whereNumber('member')->name('organization.member.block');
    Route::post('mitglieder/{member}/entsperren', [OrganizationController::class, 'unblock'])->whereNumber('member')->name('organization.member.unblock');
    Route::post('mitglieder/{member}/zwei-faktor', [OrganizationController::class, 'resetTwoFactor'])->whereNumber('member')->middleware('throttle:10,1,organization.member.reset-2fa')->name('organization.member.reset-2fa');
    Route::put('mitglieder/{member}/rolle', [OrganizationController::class, 'role'])->whereNumber('member')->name('organization.member.role');
    Route::delete('mitglieder/{member}', [OrganizationController::class, 'remove'])->whereNumber('member')->name('organization.member.destroy');
    Route::post('vorschlaege/{proposal}/bestaetigen', [OrganizationController::class, 'confirmProposal'])->whereUuid('proposal')->name('organization.proposal.confirm');
    Route::post('darstellungen/{override}/freigeben', [OrganizationController::class, 'approvePersonal'])->whereUuid('override')->name('organization.personal.approve');
    Route::post('darstellungen/{override}/ablehnen', [OrganizationController::class, 'rejectPersonal'])->whereUuid('override')->name('organization.personal.reject');
    Route::post('vorschlaege/{proposal}/ablehnen', [OrganizationController::class, 'rejectProposal'])->whereUuid('proposal')->name('organization.proposal.reject');
});
Route::middleware(['auth', 'throttle:30,1,term.organization'])->group(function () {
    Route::put('begriffe/{slug}/organisation-darstellung', [OrganizationDisplayController::class, 'update'])->where('slug', '[a-z0-9-]+')->name('term.organization');
    Route::post('begriffe/{slug}/organisation-darstellung/aus-meiner', [OrganizationDisplayController::class, 'fromPersonal'])->where('slug', '[a-z0-9-]+')->name('term.organization.from-personal');
    Route::delete('begriffe/{slug}/organisation-darstellung', [OrganizationDisplayController::class, 'destroy'])->where('slug', '[a-z0-9-]+')->name('term.organization.destroy');
});

// Interaktive Doku der öffentlichen API (OpenAPI 3.1, #26)
Route::view('api/docs', 'api-docs')->name('api.docs');
// Swagger-Seite mit «Try it out» (#157)
Route::view('api/swagger', 'api-swagger')->name('api.swagger');

// Anmeldung lokaler Konten (DEC-014); keine Registrierung
Route::middleware('guest')->group(function () {
    Route::get('anmelden', [LoginController::class, 'create'])->name('login');
    Route::post('anmelden', [LoginController::class, 'store'])->middleware('throttle:anmeldung')->name('login.store');
    Route::get('anmelden/code', [TwoFactorController::class, 'challenge'])->name('login.two-factor');
    Route::post('anmelden/code', [TwoFactorController::class, 'verify'])->middleware('throttle:anmeldung-code')->name('login.two-factor.verify');
    Route::post('anmelden/code/abbrechen', [TwoFactorController::class, 'cancel'])->name('login.two-factor.cancel');
    // Zweiten Faktor selbst zurücksetzen (#403): Link per Mail, dann E-Mail und Passwort
    Route::post('anmelden/code/zuruecksetzen', [TwoFactorResetController::class, 'request'])->middleware('throttle:5,1,two-factor.reset.request')->name('two-factor.reset.request');
    Route::get('zwei-faktor-zuruecksetzen/{user}/{hash}', [TwoFactorResetController::class, 'show'])->whereUuid('user')->middleware('signed')->name('two-factor.reset');
    Route::post('zwei-faktor-zuruecksetzen/{user}/{hash}', [TwoFactorResetController::class, 'reset'])->whereUuid('user')->middleware(['signed', 'throttle:10,1,two-factor.reset.confirm'])->name('two-factor.reset.confirm');

    // Selbstregistrierung mit Double-Opt-in und «Passwort vergessen» (#41); nur mit eingerichtetem Mailversand
    Route::get('registrieren', [RegisterController::class, 'create'])->name('register');
    Route::post('registrieren', [RegisterController::class, 'store'])->middleware('throttle:5,1,register.store')->name('register.store');
    Route::get('passwort-vergessen', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('passwort-vergessen', [PasswordResetController::class, 'store'])->middleware('throttle:5,1,password.email')->name('password.email');
});
// Neues Passwort setzen: auch angemeldet, der Link kommt dann aus «Mein Konto» (#837)
Route::get('passwort-zuruecksetzen/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
Route::post('passwort-zuruecksetzen', [PasswordResetController::class, 'update'])->middleware('throttle:10,1,password.update')->name('password.update');
// Neuen zweiten Faktor einrichten, nachdem die Benutzerverwaltung ihn zurückgesetzt hat (#894); Pfad: `eduksx.account_management.link`
Route::get('konto/zweiter-faktor', [SecondFactorSetupController::class, 'done'])->name('second-factor.done');
Route::get('konto/zweiter-faktor/{token}', [SecondFactorSetupController::class, 'show'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:20,1,second-factor.setup')->name('second-factor.setup');
Route::post('konto/zweiter-faktor/{token}', [SecondFactorSetupController::class, 'store'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:10,1,second-factor.store')->name('second-factor.store');
// Testkonten für die Bildschirmfotos der Anleitung (#671, E7): nur mit GLOSSARY_DOKU_LOGIN_TOKEN, sonst 404
Route::post('doku/anmelden', [DokuLoginController::class, 'store'])
    ->withoutMiddleware(PreventRequestForgery::class)->middleware('throttle:10,1,doku.login')->name('doku.login');
Route::post('abmelden', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');
// Anmeldung mit Microsoft (#45): auch für angemeldete Konten (Verknüpfen nach Passwortbestätigung)
// Verknüpfen mit Ident abbrechen und dort abmelden (#185)
Route::get('anmelden/ident/abgemeldet', [IdentController::class, 'signedOut'])->middleware('throttle:20,1,ident.signed-out')->name('ident.signed-out');
Route::get('anmelden/ident/abbrechen', [IdentController::class, 'abort'])->middleware('throttle:20,1,ident.abort')->name('ident.abort');
// Ruhendes Konto aus Ident übernehmen oder löschen (#186, GR8): nur mit dem Link aus der Mitteilung
Route::middleware(['signed', 'throttle:20,1,account.resting'])->prefix('konto-ruht/{user}/{hash}')->whereUuid('user')->group(function () {
    Route::get('/', [RestingAccountController::class, 'show'])->name('account.resting');
    Route::post('uebernehmen', [RestingAccountController::class, 'adopt'])->name('account.resting.adopt');
    Route::get('uebernehmen', [RestingAccountController::class, 'confirmed'])->name('account.resting.confirmed');
    Route::post('abschliessen', [RestingAccountController::class, 'complete'])->name('account.resting.complete');
    Route::post('loeschen', [RestingAccountController::class, 'destroy'])->name('account.resting.delete');
});
Route::get('anmelden/microsoft', [SsoController::class, 'redirect'])->middleware('throttle:20,1,sso.microsoft')->name('sso.microsoft');
Route::get('anmelden/microsoft/rueckkehr', [SsoController::class, 'callback'])->middleware('throttle:20,1,sso.microsoft.callback')->name('sso.microsoft.callback');

// Bestätigungslink der Registrierung (signiert, 60 Minuten; ohne Anmeldung)
Route::get('registrieren/bestaetigen/{user}/{hash}', [RegisterController::class, 'verify'])
    ->middleware(['signed', 'throttle:10,1,register.verify'])->whereUuid('user')->name('register.verify');
// Bestätigung der neuen E-Mail-Adresse (#416): auch ohne Anmeldung, z. B. auf dem Handy
Route::get('konto/email/bestaetigen/{user}/{hash}', [EmailChangeController::class, 'confirm'])
    ->middleware(['signed', 'throttle:10,1,account.email.confirm'])->whereUuid('user')->name('account.email.confirm');

// Konto löschen ohne eigenes Passwort (#445): Link an die eigene Adresse, auch ohne Anmeldung
Route::get('konto/loeschen/bestaetigen/{user}/{hash}', [AccountDeletionController::class, 'show'])
    ->middleware(['signed', 'throttle:10,1,account.delete.confirm'])->whereUuid('user')->name('account.delete.confirm');
Route::post('konto/loeschen/bestaetigen/{user}/{hash}', [AccountDeletionController::class, 'destroy'])
    ->middleware(['signed', 'throttle:10,1,account.delete.confirm.post'])->whereUuid('user')->name('account.delete.confirm.post');

// Mein Konto (#39): für alle angemeldeten Konten, auch Community
Route::middleware('auth')->prefix('konto')->group(function () {
    Route::get('/', [AccountController::class, 'show'])->name('account');
    Route::put('/', [AccountController::class, 'update'])->name('account.update');
    Route::get('meine-daten', [AccountController::class, 'data'])->middleware('throttle:10,1,account.data')->name('account.data');
    Route::post('news', [AccountController::class, 'news'])->middleware('throttle:10,1,account.news')->name('account.news');
    // ausgeblendete Hinweise wieder anzeigen (#469)
    Route::post('hinweise', [AccountController::class, 'resetNotices'])->middleware('throttle:10,1,account.notices')->name('account.notices');
    // Als Moderator/in bewerben (#460)
    Route::post('moderation', [AccountController::class, 'applyModeration'])->middleware('throttle:5,1,account.moderation')->name('account.moderation');
    Route::delete('moderation/{roleRequest}', [AccountController::class, 'withdrawModeration'])->whereNumber('roleRequest')->name('account.moderation.withdraw');
    Route::put('passwort', [AccountController::class, 'password'])->middleware('throttle:10,1,account.password')->name('account.password');
    // Konto ohne eigenes Passwort (#837): Link zum Setzen an die eigene Adresse
    Route::post('passwort-link', [AccountController::class, 'passwordLink'])->middleware('throttle:5,1,account.password-link')->name('account.password-link');
    // E-Mail-Adresse ändern mit Bestätigung (#416)
    Route::post('email', [EmailChangeController::class, 'request'])->middleware('throttle:5,1,account.email')->name('account.email');
    Route::post('loeschen', [AccountController::class, 'destroy'])->middleware('throttle:5,1,account.destroy')->name('account.destroy');
    Route::post('anmeldedienste/microsoft', [SsoController::class, 'startLink'])->middleware('throttle:5,1,account.identities.microsoft')->name('account.identities.microsoft');
    // EduKSX-Ident (#185): die Rückkehr läuft über die Routen von eduksx/core (/anmelden/extern/…)
    Route::post('anmeldedienste/ident', [IdentController::class, 'startLink'])->middleware('throttle:5,1,account.identities.ident')->name('account.identities.ident');
    Route::post('anmeldedienste/ident/bestaetigen', [IdentController::class, 'confirmAtIdent'])->middleware('throttle:10,1,account.identities.ident.confirm')->name('account.identities.ident.confirm');
    // vor dem Verknüpfen zeigen, mit welchem Konto von Ident (#808)
    Route::get('anmeldedienste/ident/pruefen', [IdentController::class, 'linkCheck'])->middleware('throttle:20,1,ident.link-check')->name('ident.link-check');
    Route::post('anmeldedienste/ident/pruefen', [IdentController::class, 'confirmLinkCheck'])->middleware('throttle:10,1,ident.link-check.confirm')->name('ident.link-check.confirm');
    Route::post('anmeldedienste/ident/anderes', [IdentController::class, 'otherLinkCheck'])->middleware('throttle:10,1,ident.link-check.other')->name('ident.link-check.other');
    Route::post('anmeldedienste/ident/abbrechen', [IdentController::class, 'cancelLinkCheck'])->middleware('throttle:10,1,ident.link-check.cancel')->name('ident.link-check.cancel');
    Route::delete('anmeldedienste/ident/{link}', [IdentController::class, 'unlink'])->whereUuid('link')->middleware('throttle:5,1,account.identities.ident.destroy')->name('account.identities.ident.destroy');
    Route::delete('anmeldedienste/{identity}', [SsoController::class, 'unlink'])->whereNumber('identity')->middleware('throttle:5,1,account.identities.destroy')->name('account.identities.destroy');

    // Zweiter Faktor (#11, #37): Pflicht für privilegierte Rechte, sonst freiwillig
    Route::get('zwei-faktor', [TwoFactorController::class, 'setup'])->name('account.two-factor');
    Route::post('zwei-faktor', [TwoFactorController::class, 'confirm'])->middleware('throttle:10,1,account.two-factor.confirm')->name('account.two-factor.confirm');
    Route::post('zwei-faktor/codes', [TwoFactorController::class, 'recoveryCodes'])->name('account.two-factor.codes');
});

// Administration: nur angemeldet, mit einem Recht ausser «Vorschläge einreichen» und mit zweitem Faktor; jede
// Aktion zusätzlich mit ihrem Recht (#36)
Route::middleware(['auth', 'can:administration.access', RequireTwoFactor::class])->prefix('admin')->group(function () {
    Route::get('/', DashboardController::class)->name('admin.dashboard');

    // Redaktion (#14)
    Route::get('begriffe', [TermController::class, 'index'])->middleware('can:edit-terms')->name('admin.terms');
    Route::post('begriffe/veroeffentlichen', [TermController::class, 'publish'])->middleware('can:publish')->name('admin.terms.publish');
    Route::get('begriffe/neu', [TermController::class, 'create'])->middleware('can:edit-terms')->name('admin.terms.create');
    // Abgleich mit dem Master (#180): ansehen und ein-/ausblenden mit «edit-terms», jetzt abgleichen mit «settings»
    Route::get('abgleich', [MasterSyncController::class, 'index'])->middleware('can:edit-terms')->name('admin.master-sync');
    Route::post('abgleich/sichtbarkeit', [MasterSyncController::class, 'visibility'])->middleware('can:edit-terms')->name('admin.master-sync.visibility');
    Route::post('abgleich/jetzt', [MasterSyncController::class, 'run'])->middleware(['can:settings', 'throttle:5,10,admin.master-sync.run'])->name('admin.master-sync.run');
    // Einsammeln und Prüfen (Konzept Einsammeln, Prototyp)
    Route::get('einsammeln', [CurationController::class, 'index'])->middleware('can:edit-terms')->name('admin.curation');
    Route::post('einsammeln/text', [CurationController::class, 'scan'])->middleware(['can:edit-terms', 'throttle:20,1,admin.curation.scan'])->name('admin.curation.scan');
    Route::post('begriffe', [TermController::class, 'store'])->middleware('can:edit-terms')->name('admin.terms.store');
    Route::get('begriffe/{term}', [TermController::class, 'show'])->whereUuid('term')->middleware('can:edit-terms')->name('admin.terms.show');
    Route::get('begriffe/{term}/bearbeiten', [TermController::class, 'edit'])->whereUuid('term')->middleware('can:edit-terms')->name('admin.terms.edit');
    Route::put('begriffe/{term}', [TermController::class, 'update'])->whereUuid('term')->middleware('can:edit-terms')->name('admin.terms.update');
    Route::patch('begriffe/{term}/feld', [TermController::class, 'updateField'])->whereUuid('term')->middleware('can:edit-terms')->name('admin.terms.field');
    Route::post('begriffe/{term}/veroeffentlichen', [TermController::class, 'publishOne'])->whereUuid('term')->middleware('can:publish')->name('admin.terms.publish-one');
    // zwei Revisionen vergleichen (#529)
    Route::get('begriffe/{term}/vergleich', RevisionCompareController::class)->whereUuid('term')->middleware('can:edit-terms')->name('admin.terms.compare');
    Route::post('begriffe/{term}/wiederherstellen', [TermController::class, 'restore'])->whereUuid('term')->middleware('can:edit-terms')->name('admin.terms.restore');
    // Statistik ohne Cookies (#495)
    Route::get('statistik', StatisticsController::class)->middleware('can:edit-terms')->name('admin.statistics');
    // Kandidaten aus Erweiterung und Einbindung (#480, DEC-042 M10)
    Route::get('kandidaten', [CandidateAdminController::class, 'index'])->middleware('can:edit-terms')->name('admin.candidates');
    Route::post('kandidaten/{candidate}/entscheid', [CandidateAdminController::class, 'decide'])->whereUuid('candidate')->middleware('can:edit-terms')->name('admin.candidates.decide');
    // Recherche bestätigen (#479): ab Moderator/in (Recht «Vorschläge prüfen»), zweiter Faktor über /admin
    Route::post('begriffe/{term}/recherche-geprueft', [TermController::class, 'confirmReview'])->whereUuid('term')->middleware('can:moderate')->name('admin.terms.review');
    Route::post('begriffe/{term}/zurueckziehen', [TermController::class, 'unpublish'])->whereUuid('term')->middleware('can:publish')->name('admin.terms.unpublish');

    // Doppelte (#16): anzeigen, zusammenführen oder als mehrdeutig belassen
    Route::middleware('can:edit-terms')->group(function () {
        Route::get('doppelte', [DuplicateController::class, 'index'])->name('admin.duplicates');
        Route::post('doppelte/belassen', [DuplicateController::class, 'dismiss'])->name('admin.duplicates.dismiss');
        Route::post('doppelte/zuruecksetzen', [DuplicateController::class, 'reset'])->name('admin.duplicates.reset');
        Route::get('doppelte/zusammenfuehren', [DuplicateController::class, 'create'])->name('admin.duplicates.merge');
        Route::post('doppelte/zusammenfuehren', [DuplicateController::class, 'store'])->name('admin.duplicates.merge.store');

        // Suchen ohne Treffer (X4, #285)
        Route::get('suchen-ohne-treffer', [AdminSearchMissController::class, 'index'])->name('admin.search-misses');
        Route::delete('suchen-ohne-treffer/{id}', [AdminSearchMissController::class, 'destroy'])->whereNumber('id')->name('admin.search-misses.destroy');

        // Quellenprüfung (#69)
        Route::get('pruefung', [SourceCheckController::class, 'index'])->name('admin.source-check');
        Route::put('begriffe/{term}/herkunft', [SourceCheckController::class, 'update'])->whereUuid('term')->name('admin.terms.sources');
    });

    // Listen: Kategorien und Herkunft
    Route::middleware('can:lists')->group(function () {
        Route::get('listen', [ListController::class, 'index'])->name('admin.lists');
        Route::get('listen/{list}/export', [ListController::class, 'export'])->whereIn('list', ['kategorien', 'herkunft'])->name('admin.lists.export');
        Route::post('listen/{list}/import', [ListController::class, 'preview'])->whereIn('list', ['kategorien', 'herkunft'])->middleware('throttle:20,1,admin.lists.import')->name('admin.lists.import');
        Route::post('listen/{list}/import/{token}', [ListController::class, 'apply'])->whereIn('list', ['kategorien', 'herkunft'])->whereUuid('token')->name('admin.lists.import.apply');
        Route::post('listen/{list}', [ListController::class, 'store'])->whereIn('list', ['kategorien', 'herkunft'])->name('admin.lists.store');
        Route::put('listen/{list}/{id}', [ListController::class, 'update'])->whereIn('list', ['kategorien', 'herkunft'])->whereUuid('id')->name('admin.lists.update');
        Route::delete('listen/{list}/{id}', [ListController::class, 'destroy'])->whereIn('list', ['kategorien', 'herkunft'])->whereUuid('id')->name('admin.lists.destroy');
    });

    // Benutzer und Rollen (#38): nur mit «manage-users»; Schutzregeln im RoleManager/AccountManager
    Route::middleware('can:manage-users')->group(function () {
        Route::get('benutzer', [UserController::class, 'index'])->name('admin.users');
        // Bewerbungen als Moderator/in (#460)
        Route::get('anfragen', [RoleRequestController::class, 'index'])->name('admin.role-requests');
        Route::post('anfragen/{roleRequest}/annehmen', [RoleRequestController::class, 'accept'])->whereNumber('roleRequest')->name('admin.role-requests.accept');
        Route::post('anfragen/{roleRequest}/ablehnen', [RoleRequestController::class, 'reject'])->whereNumber('roleRequest')->name('admin.role-requests.reject');
        Route::post('benutzer', [UserController::class, 'store'])->name('admin.users.store');
        Route::get('benutzer/{user}', [UserController::class, 'show'])->whereUuid('user')->name('admin.users.show');
        Route::get('benutzer/{user}/daten', [UserController::class, 'data'])->whereUuid('user')->middleware('throttle:10,1,admin.users.data')->name('admin.users.data');
        Route::put('benutzer/{user}/rollen', [UserController::class, 'updateRoles'])->whereUuid('user')->name('admin.users.roles');
        Route::post('benutzer/{user}/sperren', [UserController::class, 'block'])->whereUuid('user')->name('admin.users.block');
        Route::post('benutzer/{user}/entsperren', [UserController::class, 'unblock'])->whereUuid('user')->name('admin.users.unblock');
        Route::post('benutzer/{user}/passwort-link', [UserController::class, 'sendPasswordReset'])->whereUuid('user')->middleware('throttle:10,1,admin.users.password-link')->name('admin.users.password-link');
        Route::post('benutzer/{user}/zwei-faktor', [UserController::class, 'resetTwoFactor'])->whereUuid('user')->name('admin.users.reset-2fa');
        Route::post('benutzer/{user}/zwei-faktor/{reset}/{aktion}', [UserController::class, 'decideReset'])->whereUuid('user')->whereUuid('reset')->whereIn('aktion', ['bestaetigen', 'ablehnen'])->middleware('throttle:20,1,admin.users.decide-reset')->name('admin.users.decide-reset');
        Route::post('benutzer/{user}/ident/{aktion}', [UserController::class, 'ident'])->whereUuid('user')->whereIn('aktion', ['loesen', 'freigeben'])->middleware('throttle:10,1,admin.users.ident')->name('admin.users.ident');
        Route::post('benutzer/{user}/ident-anfrage/{aktion}', IdentRequestController::class)->whereUuid('user')->whereIn('aktion', ['pruefen', 'bestaetigen', 'neu', 'zustimmen'])->middleware('throttle:20,1,admin.users.ident-request')->name('admin.users.ident-request');
        // Konto löschen mit Frist (#626); wiederherstellen prüft der AccountManager (nur Super-Admins)
        Route::post('benutzer/{user}/loeschen', [UserController::class, 'destroy'])->whereUuid('user')->name('admin.users.destroy');
        Route::post('benutzer/{user}/wiederherstellen', [UserController::class, 'restore'])->whereUuid('user')->name('admin.users.restore');
        // Organisationen (#413, #414): Liste und Detail
        Route::get('organisationen', [OrganizationAdminController::class, 'index'])->name('admin.organizations');
        Route::get('organisationen/{organization}', [OrganizationAdminController::class, 'show'])->whereUuid('organization')->name('admin.organizations.show');
        Route::delete('organisationen/{organization}/domain', [OrganizationAdminController::class, 'clearDomain'])->whereUuid('organization')->name('admin.organizations.domain');
        // Rechteverwaltung der Plattform (RO14 SG6): umbenennen, sperren, verifizieren (zweiter Faktor über /admin)
        Route::put('organisationen/{organization}/name', [OrganizationAdminController::class, 'rename'])->whereUuid('organization')->name('admin.organizations.rename');
        Route::post('organisationen/{organization}/sperren', [OrganizationAdminController::class, 'lock'])->whereUuid('organization')->name('admin.organizations.lock');
        Route::post('organisationen/{organization}/entsperren', [OrganizationAdminController::class, 'unlock'])->whereUuid('organization')->name('admin.organizations.unlock');
        Route::post('organisationen/{organization}/mitglieder/{member}/admin', [OrganizationAdminController::class, 'appointAdmin'])->whereUuid('organization')->whereNumber('member')->middleware('throttle:10,1,admin.organizations.appoint-admin')->name('admin.organizations.appoint-admin');
        Route::post('organisationen/{organization}/verifizieren', [OrganizationAdminController::class, 'verify'])->whereUuid('organization')->name('admin.organizations.verify');
        Route::get('rollen', [RoleController::class, 'index'])->name('admin.roles');
        Route::post('rollen', [RoleController::class, 'store'])->name('admin.roles.store');
        Route::put('rollen/{role}', [RoleController::class, 'update'])->whereUuid('role')->name('admin.roles.update');
    });

    // Moderation der Vorschläge (#113)
    Route::middleware('can:moderate')->group(function () {
        Route::get('vorschlaege', [AdminProposalController::class, 'index'])->name('admin.proposals');
        Route::get('vorschlaege/sammeln', [AdminProposalController::class, 'bulk'])->name('admin.proposals.bulk');
        Route::post('vorschlaege/sammeln', [AdminProposalController::class, 'bulkApply'])->middleware('throttle:20,1,admin.proposals.bulk.apply')->name('admin.proposals.bulk.apply');
        Route::get('vorschlaege/{proposal}', [AdminProposalController::class, 'show'])->whereUuid('proposal')->name('admin.proposals.show');
        Route::post('vorschlaege/{proposal}/annehmen', [AdminProposalController::class, 'accept'])->whereUuid('proposal')->name('admin.proposals.accept');
        Route::post('vorschlaege/{proposal}/ablehnen', [AdminProposalController::class, 'reject'])->whereUuid('proposal')->name('admin.proposals.reject');
        Route::post('vorschlaege/{proposal}/rueckfrage', [AdminProposalController::class, 'ask'])->whereUuid('proposal')->name('admin.proposals.ask');
    });

    // Servicekonten mit Token (#47): ab Organisations-Admin
    Route::middleware('can:service-tokens')->group(function () {
        Route::get('servicekonten', [ServiceAccountController::class, 'index'])->name('admin.service');
        Route::post('servicekonten', [ServiceAccountController::class, 'store'])->name('admin.service.store');
        Route::get('servicekonten/dienste', [ServiceAccountController::class, 'services'])->name('admin.service.services');
        Route::get('servicekonten/{account}', [ServiceAccountController::class, 'show'])->whereUuid('account')->name('admin.service.show');
        Route::post('servicekonten/{account}/token', [ServiceAccountController::class, 'createToken'])->whereUuid('account')->middleware('throttle:10,1,admin.service.token')->name('admin.service.token');
        Route::put('servicekonten/{account}/scopes', [ServiceAccountController::class, 'updateScopes'])->whereUuid('account')->name('admin.service.scopes');
        Route::post('servicekonten/{account}/status', [ServiceAccountController::class, 'status'])->whereUuid('account')->name('admin.service.status');
        Route::post('servicekonten/{account}/verantwortung', [ServiceAccountController::class, 'proposeResponsible'])->whereUuid('account')->middleware('throttle:10,1,admin.service.responsible')->name('admin.service.responsible');
        Route::post('servicekonten/{account}/verantwortung/annehmen', [ServiceAccountController::class, 'acceptResponsibility'])->whereUuid('account')->middleware('throttle:10,1,admin.service.responsible.accept')->name('admin.service.responsible.accept');
        Route::delete('servicekonten/token/{token}', [ServiceAccountController::class, 'revokeToken'])->whereUuid('token')->name('admin.service.revoke');
    });

    // Allgemeine Einstellungen (#106): Recht «settings» (systemkritisch)
    Route::middleware('can:settings')->group(function () {
        Route::get('einstellungen', [SettingsController::class, 'index'])->name('admin.settings');
        Route::put('einstellungen', [SettingsController::class, 'update'])->name('admin.settings.update');
        Route::post('einstellungen/geheim/{key}', [SettingsController::class, 'secret'])->where('key', '[a-z_.]+')->middleware('throttle:10,1,admin.settings.secret')->name('admin.settings.secret');
    });

    // System (#40): nur Developer (Recht «system»)
    Route::middleware('can:system')->group(function () {
        Route::get('system', [SystemController::class, 'index'])->name('admin.system');
        // Entwicklungs-Sync (#478): Gegenstellen, Holen, Vergleichen, Hochladen
        Route::get('system/sync', [SyncController::class, 'index'])->name('admin.sync');
        Route::post('system/sync/gegenstellen', [SyncController::class, 'store'])->middleware('throttle:10,1,admin.sync.store')->name('admin.sync.store');
        Route::delete('system/sync/gegenstellen/{peer}', [SyncController::class, 'destroy'])->whereUuid('peer')->name('admin.sync.destroy');
        Route::get('system/sync/gegenstellen/{peer}', [SyncController::class, 'compare'])->whereUuid('peer')->middleware('throttle:20,1,admin.sync.compare')->name('admin.sync.compare');
        Route::post('system/sync/gegenstellen/{peer}/holen', [SyncController::class, 'pull'])->whereUuid('peer')->middleware('throttle:3,10,admin.sync.pull')->name('admin.sync.pull');
        Route::post('system/sync/gegenstellen/{peer}/synchronisieren', [SyncController::class, 'synchronize'])->whereUuid('peer')->middleware('throttle:10,10,admin.sync.synchronize')->name('admin.sync.synchronize');
        Route::get('system/sync/gegenstellen/{peer}/eintrag', [SyncController::class, 'detail'])->whereUuid('peer')->middleware('throttle:60,1,admin.sync.detail')->name('admin.sync.detail');
        // Papierkorb (#286): wiederherstellen nur Developer
        Route::get('papierkorb', [TrashController::class, 'index'])->name('admin.trash');
        Route::post('papierkorb/{kind}/{id}/wiederherstellen', [TrashController::class, 'restore'])->whereIn('kind', ['kategorien', 'herkunft', 'organisationen'])->name('admin.trash.restore');
        Route::post('system/testmail', [SystemController::class, 'testMail'])->middleware('throttle:5,1,admin.system.testmail')->name('admin.system.testmail');
        // Mail-Protokoll (#463): fehlgeschlagene Mails erneut versuchen oder verwerfen
        Route::post('system/mails/{uuid}/wiederholen', [SystemController::class, 'retryMail'])->whereUuid('uuid')->name('admin.system.mail.retry');
        Route::delete('system/mails/{uuid}', [SystemController::class, 'forgetMail'])->whereUuid('uuid')->name('admin.system.mail.forget');
        Route::post('system/update', [SystemController::class, 'requestUpdate'])->middleware('throttle:5,1,admin.system.update')->name('admin.system.update');
        Route::post('system/dump', [SystemController::class, 'dump'])->middleware('throttle:3,10,admin.system.dump')->name('admin.system.dump');
        // Sicherungen mit Wiederherstellung, nur auf dev (#355, GLOSSARY_DEV_BACKUPS)
        Route::post('system/sicherungen', [DevBackupController::class, 'store'])->middleware('throttle:5,10,admin.system.backups.store')->name('admin.system.backups.store');
        Route::post('system/wiederherstellen', [DevBackupController::class, 'restore'])->middleware('throttle:5,10,admin.system.backups.restore')->name('admin.system.backups.restore');
        Route::delete('system/sicherungen/{name}', [DevBackupController::class, 'destroy'])->where('name', '[A-Za-z0-9._-]+')->name('admin.system.backups.destroy');
    });

    // Excel (#13, #15, #111): Export des Arbeitsstands (Redaktion) getrennt vom Import mit Vorschau
    Route::get('export', [ExcelController::class, 'export'])->middleware(['can:edit-terms', 'can:export'])->name('admin.export');
    Route::post('export', [ExcelController::class, 'exportSelection'])->middleware(['can:edit-terms', 'can:export', 'throttle:30,1,admin.export.selection'])->name('admin.export.selection');
    Route::middleware('can:import')->group(function () {
        Route::get('import', [ExcelController::class, 'create'])->name('admin.import');
        Route::post('import', [ExcelController::class, 'preview'])->middleware('throttle:20,1,admin.import.preview')->name('admin.import.preview');
        Route::post('import/{token}/pruefen', [ExcelController::class, 'check'])->whereUuid('token')->middleware('throttle:30,1,admin.import.check')->name('admin.import.check');
        Route::post('import/{token}', [ExcelController::class, 'apply'])->whereUuid('token')->name('admin.import.apply');
    });
});
