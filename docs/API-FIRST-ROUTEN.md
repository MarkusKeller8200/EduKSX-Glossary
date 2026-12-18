# API-First: schreibende Web-Routen und ihre Operationen

Stand 18.12.2026, #727. Regel: API-Standard G4 Regel B (EduKSX-Architektur `docs/KONZEPT-API-GUIDELINE.md`). Jede
schreibende Web-Route nennt ihre API-Operation (Routen-Attribut `eduksx.operation`) oder steht hier als fehlend.
Geprüft von `tests/Feature/ApiFirstRoutenTest.php` mit der Liste `tests/ApiFirst/fehlende-operationen.php`; die
Prüfung aus `eduksx/core` (Konformitätstest D8) kommt dazu, sobald es sie gibt.

Zusammenfassung: 121 schreibende Web-Routen, 2 mit Operation, 18 als Ausnahme beantragt, 101 mit fehlender Operation.

| Route | Methode | Pfad (ohne Präfix der Gruppe) | Controller | Operation bzw. Art | Status |
| --- | --- | --- | --- | --- | --- |
| `search-miss` | POST | `suche/ohne-treffer` | `SearchMissController@store` | Ausnahme: Technik (Messung) | Offen |
| `candidates.store` | POST | `kandidaten` | `CandidateController@store` | Operation fehlt | Offen |
| `csp.report` | POST | `csp-bericht` | `'csp-bericht', CspReportController::clas` | Ausnahme: Technik (Browser-Bericht) | Offen |
| `privacy.store` | POST | `datenschutz/kenntnisnahme` | `PrivacyController@store` | Operation fehlt | Offen |
| `term.feedback` | POST | `begriffe/{slug}/rueckmeldung` | `TermFeedbackController@store` | Operation fehlt | Offen |
| `text-check.store` | POST | `text-pruefen` | `PublicTextCheckController@store` | Operation fehlt | Offen |
| `proposals.store` | POST | `/` | `ProposalController@store` | `createProposal` | Erledigt |
| `proposals.answer` | POST | `{proposal}/antwort` | `ProposalController@answer` | Operation fehlt | Offen |
| `proposals.withdraw` | POST | `{proposal}/zurueckziehen` | `ProposalController@withdraw` | `withdrawProposal` | Erledigt |
| `export.selection` | POST | `export` | `ExportController@selection` | Operation fehlt | Offen |
| `term.personal` | PUT | `begriffe/{slug}/meine-darstellung` | `PersonalDisplayController@update` | Operation fehlt | Offen |
| `term.personal.destroy` | DELETE | `begriffe/{slug}/meine-darstellung` | `PersonalDisplayController@destroy` | Operation fehlt | Offen |
| `organization.store` | POST | `/` | `OrganizationController@store` | Operation fehlt | Offen |
| `organization.update` | PUT | `/` | `OrganizationController@update` | Operation fehlt | Offen |
| `organization.tenant` | PUT | `tenant` | `OrganizationController@tenant` | Operation fehlt | Offen |
| `organization.domain` | PUT | `domain` | `OrganizationController@domain` | Operation fehlt | Offen |
| `organization.domain.auto` | PUT | `domain/automatisch` | `OrganizationController@domainAutoJoin` | Operation fehlt | Offen |
| `organization.destroy` | POST | `loeschen` | `OrganizationController@destroy` | Operation fehlt | Offen |
| `organization.leave` | POST | `austreten` | `OrganizationController@leave` | Operation fehlt | Offen |
| `organization.invite` | POST | `einladungen` | `OrganizationController@invite` | Operation fehlt | Offen |
| `organization.invitation.destroy` | DELETE | `einladungen/{invitation}` | `OrganizationController@revokeInvitation` | Operation fehlt | Offen |
| `organization.invitation.accept` | POST | `einladungen/{invitation}/annehmen` | `OrganizationController@accept` | Operation fehlt | Offen |
| `organization.invitation.decline` | POST | `einladungen/{invitation}/ablehnen` | `OrganizationController@decline` | Operation fehlt | Offen |
| `organization.member.block` | POST | `mitglieder/{member}/sperren` | `OrganizationController@block` | Operation fehlt | Offen |
| `organization.member.unblock` | POST | `mitglieder/{member}/entsperren` | `OrganizationController@unblock` | Operation fehlt | Offen |
| `organization.member.reset-2fa` | POST | `mitglieder/{member}/zwei-faktor` | `OrganizationController@resetTwoFactor` | Operation fehlt | Offen |
| `organization.member.role` | PUT | `mitglieder/{member}/rolle` | `OrganizationController@role` | Operation fehlt | Offen |
| `organization.member.destroy` | DELETE | `mitglieder/{member}` | `OrganizationController@remove` | Operation fehlt | Offen |
| `organization.proposal.confirm` | POST | `vorschlaege/{proposal}/bestaetigen` | `OrganizationController@confirmProposal` | Operation fehlt | Offen |
| `organization.personal.approve` | POST | `darstellungen/{override}/freigeben` | `OrganizationController@approvePersonal` | Operation fehlt | Offen |
| `organization.personal.reject` | POST | `darstellungen/{override}/ablehnen` | `OrganizationController@rejectPersonal` | Operation fehlt | Offen |
| `organization.proposal.reject` | POST | `vorschlaege/{proposal}/ablehnen` | `OrganizationController@rejectProposal` | Operation fehlt | Offen |
| `term.organization` | PUT | `begriffe/{slug}/organisation-darstellung` | `OrganizationDisplayController@update` | Operation fehlt | Offen |
| `term.organization.from-personal` | POST | `begriffe/{slug}/organisation-darstellung/aus-meiner` | `OrganizationDisplayController@fromPersonal` | Operation fehlt | Offen |
| `term.organization.destroy` | DELETE | `begriffe/{slug}/organisation-darstellung` | `OrganizationDisplayController@destroy` | Operation fehlt | Offen |
| `login.store` | POST | `anmelden` | `LoginController@store` | Ausnahme: Anmeldung | Offen |
| `login.two-factor.verify` | POST | `anmelden/code` | `TwoFactorController@verify` | Ausnahme: Anmeldung | Offen |
| `login.two-factor.cancel` | POST | `anmelden/code/abbrechen` | `TwoFactorController@cancel` | Ausnahme: Anmeldung | Offen |
| `two-factor.reset.request` | POST | `anmelden/code/zuruecksetzen` | `TwoFactorResetController@request` | Ausnahme: Anmeldung | Offen |
| `two-factor.reset.confirm` | POST | `zwei-faktor-zuruecksetzen/{user}/{hash}` | `TwoFactorResetController@reset` | Ausnahme: Anmeldung | Offen |
| `register.store` | POST | `registrieren` | `RegisterController@store` | Ausnahme: Anmeldung | Offen |
| `password.email` | POST | `passwort-vergessen` | `PasswordResetController@store` | Ausnahme: Anmeldung | Offen |
| `password.update` | POST | `passwort-zuruecksetzen` | `PasswordResetController@update` | Ausnahme: Anmeldung | Offen |
| `doku.login` | POST | `doku/anmelden` | `DokuLoginController@store` | Ausnahme: Anmeldung (Testkonten) | Offen |
| `logout` | POST | `abmelden` | `LoginController@destroy` | Ausnahme: Sitzung | Offen |
| `account.delete.confirm.post` | POST | `konto/loeschen/bestaetigen/{user}/{hash}` | `AccountDeletionController@destroy` | Ausnahme: Zwischenschritt (Bestätigungslink zu account.destroy) | Offen |
| `account.update` | PUT | `/` | `AccountController@update` | Operation fehlt | Offen |
| `account.news` | POST | `news` | `AccountController@news` | Operation fehlt | Offen |
| `account.notices` | POST | `hinweise` | `AccountController@resetNotices` | Ausnahme: Oberfläche (Hinweise) | Offen |
| `account.moderation` | POST | `moderation` | `AccountController@applyModeration` | Operation fehlt | Offen |
| `account.moderation.withdraw` | DELETE | `moderation/{roleRequest}` | `AccountController@withdrawModeration` | Operation fehlt | Offen |
| `account.password` | PUT | `passwort` | `AccountController@password` | Operation fehlt | Offen |
| `account.email` | POST | `email` | `EmailChangeController@request` | Operation fehlt | Offen |
| `account.destroy` | POST | `loeschen` | `AccountController@destroy` | Operation fehlt | Offen |
| `account.identities.microsoft` | POST | `anmeldedienste/microsoft` | `SsoController@startLink` | Ausnahme: Anmeldung (Weiterleitung zu Microsoft) | Offen |
| `account.identities.destroy` | DELETE | `anmeldedienste/{identity}` | `SsoController@unlink` | Operation fehlt | Offen |
| `account.two-factor.confirm` | POST | `zwei-faktor` | `TwoFactorController@confirm` | Operation fehlt | Offen |
| `account.two-factor.codes` | POST | `zwei-faktor/codes` | `TwoFactorController@recoveryCodes` | Operation fehlt | Offen |
| `admin.terms.publish` | POST | `begriffe/veroeffentlichen` | `TermController@publish` | Operation fehlt | Offen |
| `admin.master-sync.visibility` | POST | `abgleich/sichtbarkeit` | `MasterSyncController@visibility` | Operation fehlt | Offen |
| `admin.master-sync.run` | POST | `abgleich/jetzt` | `MasterSyncController@run` | Operation fehlt | Offen |
| `admin.curation.scan` | POST | `einsammeln/text` | `CurationController@scan` | Operation fehlt | Offen |
| `admin.terms.store` | POST | `begriffe` | `TermController@store` | Operation fehlt | Offen |
| `admin.terms.update` | PUT | `begriffe/{term}` | `TermController@update` | Operation fehlt | Offen |
| `admin.terms.field` | PATCH | `begriffe/{term}/feld` | `TermController@updateField` | Operation fehlt | Offen |
| `admin.terms.publish-one` | POST | `begriffe/{term}/veroeffentlichen` | `TermController@publishOne` | Operation fehlt | Offen |
| `admin.terms.restore` | POST | `begriffe/{term}/wiederherstellen` | `TermController@restore` | Operation fehlt | Offen |
| `admin.candidates.decide` | POST | `kandidaten/{candidate}/entscheid` | `CandidateAdminController@decide` | Operation fehlt | Offen |
| `admin.terms.review` | POST | `begriffe/{term}/recherche-geprueft` | `TermController@confirmReview` | Operation fehlt | Offen |
| `admin.terms.unpublish` | POST | `begriffe/{term}/zurueckziehen` | `TermController@unpublish` | Operation fehlt | Offen |
| `admin.duplicates.dismiss` | POST | `doppelte/belassen` | `DuplicateController@dismiss` | Operation fehlt | Offen |
| `admin.duplicates.reset` | POST | `doppelte/zuruecksetzen` | `DuplicateController@reset` | Operation fehlt | Offen |
| `admin.duplicates.merge.store` | POST | `doppelte/zusammenfuehren` | `DuplicateController@store` | Operation fehlt | Offen |
| `admin.search-misses.destroy` | DELETE | `suchen-ohne-treffer/{id}` | `AdminSearchMissController@destroy` | Operation fehlt | Offen |
| `admin.terms.sources` | PUT | `begriffe/{term}/herkunft` | `SourceCheckController@update` | Operation fehlt | Offen |
| `admin.lists.import` | POST | `listen/{list}/import` | `ListController@preview` | Ausnahme: Zwischenschritt (Vorschau zu admin.lists.import.apply) | Offen |
| `admin.lists.import.apply` | POST | `listen/{list}/import/{token}` | `ListController@apply` | Operation fehlt | Offen |
| `admin.lists.store` | POST | `listen/{list}` | `ListController@store` | Operation fehlt | Offen |
| `admin.lists.update` | PUT | `listen/{list}/{id}` | `ListController@update` | Operation fehlt | Offen |
| `admin.lists.destroy` | DELETE | `listen/{list}/{id}` | `ListController@destroy` | Operation fehlt | Offen |
| `admin.role-requests.accept` | POST | `anfragen/{roleRequest}/annehmen` | `RoleRequestController@accept` | Operation fehlt | Offen |
| `admin.role-requests.reject` | POST | `anfragen/{roleRequest}/ablehnen` | `RoleRequestController@reject` | Operation fehlt | Offen |
| `admin.users.store` | POST | `benutzer` | `UserController@store` | Operation fehlt | Offen |
| `admin.users.roles` | PUT | `benutzer/{user}/rollen` | `UserController@updateRoles` | Operation fehlt | Offen |
| `admin.users.block` | POST | `benutzer/{user}/sperren` | `UserController@block` | Operation fehlt | Offen |
| `admin.users.unblock` | POST | `benutzer/{user}/entsperren` | `UserController@unblock` | Operation fehlt | Offen |
| `admin.users.password-link` | POST | `benutzer/{user}/passwort-link` | `UserController@sendPasswordReset` | Operation fehlt | Offen |
| `admin.users.reset-2fa` | POST | `benutzer/{user}/zwei-faktor` | `UserController@resetTwoFactor` | Operation fehlt | Offen |
| `admin.users.destroy` | POST | `benutzer/{user}/loeschen` | `UserController@destroy` | Operation fehlt | Offen |
| `admin.users.restore` | POST | `benutzer/{user}/wiederherstellen` | `UserController@restore` | Operation fehlt | Offen |
| `admin.organizations.domain` | DELETE | `organisationen/{organization}/domain` | `OrganizationAdminController@clearDomain` | Operation fehlt | Offen |
| `admin.roles.store` | POST | `rollen` | `RoleController@store` | Operation fehlt | Offen |
| `admin.roles.update` | PUT | `rollen/{role}` | `RoleController@update` | Operation fehlt | Offen |
| `admin.proposals.bulk.apply` | POST | `vorschlaege/sammeln` | `AdminProposalController@bulkApply` | Operation fehlt | Offen |
| `admin.proposals.accept` | POST | `vorschlaege/{proposal}/annehmen` | `AdminProposalController@accept` | Operation fehlt | Offen |
| `admin.proposals.reject` | POST | `vorschlaege/{proposal}/ablehnen` | `AdminProposalController@reject` | Operation fehlt | Offen |
| `admin.proposals.ask` | POST | `vorschlaege/{proposal}/rueckfrage` | `AdminProposalController@ask` | Operation fehlt | Offen |
| `admin.service.store` | POST | `servicekonten` | `ServiceAccountController@store` | Operation fehlt | Offen |
| `admin.service.token` | POST | `servicekonten/{account}/token` | `ServiceAccountController@createToken` | Operation fehlt | Offen |
| `admin.service.scopes` | PUT | `servicekonten/{account}/scopes` | `ServiceAccountController@updateScopes` | Operation fehlt | Offen |
| `admin.service.status` | POST | `servicekonten/{account}/status` | `ServiceAccountController@status` | Operation fehlt | Offen |
| `admin.service.revoke` | DELETE | `servicekonten/token/{token}` | `ServiceAccountController@revokeToken` | Operation fehlt | Offen |
| `admin.settings.update` | PUT | `einstellungen` | `SettingsController@update` | Operation fehlt | Offen |
| `admin.settings.secret` | POST | `einstellungen/geheim/{key}` | `SettingsController@secret` | Operation fehlt | Offen |
| `admin.sync.store` | POST | `system/sync/gegenstellen` | `SyncController@store` | Operation fehlt | Offen |
| `admin.sync.destroy` | DELETE | `system/sync/gegenstellen/{peer}` | `SyncController@destroy` | Operation fehlt | Offen |
| `admin.sync.pull` | POST | `system/sync/gegenstellen/{peer}/holen` | `SyncController@pull` | Operation fehlt | Offen |
| `admin.sync.synchronize` | POST | `system/sync/gegenstellen/{peer}/synchronisieren` | `SyncController@synchronize` | Operation fehlt | Offen |
| `admin.trash.restore` | POST | `papierkorb/{kind}/{id}/wiederherstellen` | `TrashController@restore` | Operation fehlt | Offen |
| `admin.system.testmail` | POST | `system/testmail` | `SystemController@testMail` | Operation fehlt | Offen |
| `admin.system.mail.retry` | POST | `system/mails/{uuid}/wiederholen` | `SystemController@retryMail` | Operation fehlt | Offen |
| `admin.system.mail.forget` | DELETE | `system/mails/{uuid}` | `SystemController@forgetMail` | Operation fehlt | Offen |
| `admin.system.update` | POST | `system/update` | `SystemController@requestUpdate` | Operation fehlt | Offen |
| `admin.system.dump` | POST | `system/dump` | `SystemController@dump` | Operation fehlt | Offen |
| `admin.system.backups.store` | POST | `system/sicherungen` | `DevBackupController@store` | Operation fehlt | Offen |
| `admin.system.backups.restore` | POST | `system/wiederherstellen` | `DevBackupController@restore` | Operation fehlt | Offen |
| `admin.system.backups.destroy` | DELETE | `system/sicherungen/{name}` | `DevBackupController@destroy` | Operation fehlt | Offen |
| `admin.export.selection` | POST | `export` | `ExcelController@exportSelection` | Operation fehlt | Offen |
| `admin.import.preview` | POST | `import` | `ExcelController@preview` | Ausnahme: Zwischenschritt (Assistent Excel-Import) | Offen |
| `admin.import.check` | POST | `import/{token}/pruefen` | `ExcelController@check` | Ausnahme: Zwischenschritt (Assistent Excel-Import) | Offen |
| `admin.import.apply` | POST | `import/{token}` | `ExcelController@apply` | Operation fehlt | Offen |

«Offen» heisst: Operation in der Beschreibung ergänzen (Vertrag zuerst, Regel A) bzw. Ausnahme im Register der
Architektur eintragen. Die Reihenfolge legt ein eigenes Issue je Bereich fest.
