# Datenklassen je Spalte

Erzeugt aus `app/Data/DataClasses.php` mit `php artisan glossary:datenklassen` – nicht von Hand ändern.
Regeln nach dem DB-Standard (B2): In der Historie (`data_changes`) stehen Werte nur bei den Klassen öffentlich
und intern, sonst nur «changed». Abbilder (Revisionen) enthalten nur Felder der Klassen öffentlich und intern.

| Klasse | In der Historie | Beim Löschen der Person |
| --- | --- | --- |
| öffentlich | alter und neuer Wert | bleibt |
| intern | alter und neuer Wert | bleibt |
| personenbezogen | nur «changed» | Bezug pseudonymisieren |
| besonders schützenswert | nur «changed» | sofort löschen |
| geheim | nur «changed» | löschen |

## `access_states`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `organization_id` | intern |
| `security_version` | intern |
| `configuration_version` | intern |
| `synced_at` | intern |
| `gap_at` | intern |
| `released` | intern |
| `released_version` | intern |
| `purge_at` | intern |
| `source` | intern |
| `created_at` | intern |
| `updated_at` | intern |

## `access_state_entries`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `organization_id` | intern |
| `kind` | intern |
| `entry_id` | personenbezogen |
| `effect` | intern |
| `security_version` | intern |
| `effective_at` | intern |
| `purge_at` | intern |
| `source` | intern |
| `kept_from` | personenbezogen |
| `created_at` | intern |
| `updated_at` | intern |

## `access_rest_register`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `position` | intern |
| `pending_at` | intern |
| `pending_reason` | intern |
| `created_at` | intern |
| `updated_at` | intern |

## `access_ident_transitions`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `organization_id` | intern |
| `ident_organization_id` | intern |
| `started_at` | intern |
| `ended_at` | intern |
| `returned_at` | intern |
| `reconciled_at` | intern |
| `created_at` | intern |
| `updated_at` | intern |

## `access_assignments`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `organization_id` | intern |
| `actor` | intern |
| `subject` | personenbezogen |
| `function_role` | personenbezogen |
| `module_roles` | intern |
| `scopes` | personenbezogen |
| `valid_from` | intern |
| `valid_until` | intern |
| `basis` | personenbezogen |
| `substitute_for` | personenbezogen |
| `delegated_from` | intern |
| `state` | personenbezogen |
| `sensitive` | intern |
| `requested_by_id` | personenbezogen |
| `decided_by_id` | personenbezogen |
| `decided_at` | intern |
| `ended_by_id` | personenbezogen |
| `ended_at` | intern |
| `reviewed_at` | intern |
| `resumed_at` | intern |
| `review_reported_at` | intern |
| `dormant_at` | intern |
| `dormant_reason` | intern |
| `created_at` | intern |
| `created_by_id` | personenbezogen |
| `updated_at` | intern |
| `updated_by_id` | personenbezogen |
| `lock_version` | intern |

## `access_mappings`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `organization_id` | intern |
| `version` | intern |
| `base_version` | intern |
| `content` | intern |
| `fingerprint` | intern |
| `manifest` | intern |
| `state` | intern |
| `needs_approval` | intern |
| `approved_by_id` | personenbezogen |
| `approved_at` | intern |
| `published_at` | intern |
| `superseded_at` | intern |
| `created_at` | intern |
| `created_by_id` | personenbezogen |
| `updated_at` | intern |
| `updated_by_id` | personenbezogen |
| `lock_version` | intern |

## `access_manifest_releases`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `organization_id` | intern |
| `snapshot` | intern |
| `auto_release` | intern |
| `state` | intern |
| `requested_by_id` | personenbezogen |
| `decided_by_id` | personenbezogen |
| `decided_at` | intern |
| `reference` | intern |
| `superseded_at` | intern |
| `created_at` | intern |
| `created_by_id` | personenbezogen |
| `updated_at` | intern |
| `updated_by_id` | personenbezogen |
| `lock_version` | intern |

## `access_custom_roles`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `organization_id` | intern |
| `key` | intern |
| `parent` | intern |
| `name` | intern |
| `archived_at` | intern |
| `archived_by_id` | personenbezogen |
| `draft` | intern |
| `retired_at` | intern |
| `retired_by_id` | personenbezogen |
| `successor` | intern |
| `created_at` | intern |
| `created_by_id` | personenbezogen |
| `updated_at` | intern |
| `updated_by_id` | personenbezogen |
| `lock_version` | intern |

## `access_platform_assignments`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `actor` | intern |
| `subject` | personenbezogen |
| `role` | personenbezogen |
| `valid_from` | intern |
| `valid_until` | intern |
| `state` | intern |
| `reference` | intern |
| `requested_by_id` | personenbezogen |
| `decided_by_id` | personenbezogen |
| `decided_at` | intern |
| `ended_by_id` | personenbezogen |
| `ended_at` | intern |
| `reviewed_at` | intern |
| `resumed_at` | intern |
| `review_reported_at` | intern |
| `tier` | intern |
| `sighted_at` | intern |
| `sighted_by_id` | personenbezogen |
| `dormant_at` | intern |
| `dormant_reason` | intern |
| `created_at` | intern |
| `created_by_id` | personenbezogen |
| `updated_at` | intern |
| `updated_by_id` | personenbezogen |

## `access_role_proposals`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `organization_id` | intern |
| `subject` | personenbezogen |
| `previous_role` | personenbezogen |
| `role` | personenbezogen |
| `state` | intern |
| `reference` | intern |
| `assignment_id` | intern |
| `decided_by_id` | personenbezogen |
| `decided_at` | intern |
| `expires_at` | intern |
| `created_at` | intern |
| `created_by_id` | personenbezogen |
| `updated_at` | intern |
| `updated_by_id` | personenbezogen |

## `access_emergency_grants`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `organization_id` | intern |
| `subject` | personenbezogen |
| `abilities` | intern |
| `cause` | intern |
| `reference` | intern |
| `started_at` | personenbezogen |
| `ends_at` | intern |
| `ended_at` | personenbezogen |
| `end_kind` | intern |
| `review_due_on` | intern |
| `reviewed_at` | intern |
| `reviewed_by_id` | personenbezogen |
| `review_result` | personenbezogen |
| `escalated_at` | intern |
| `created_at` | intern |
| `created_by_id` | personenbezogen |
| `updated_at` | intern |
| `updated_by_id` | personenbezogen |

## `access_platform_audit_requests`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `account` | personenbezogen |
| `case_number` | intern |
| `requested_by` | personenbezogen |
| `created_at` | intern |
| `expires_at` | intern |

## `access_closed_audit_requests`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `organization_id` | intern |
| `kind` | intern |
| `account` | personenbezogen |
| `case_number` | intern |
| `requested_by` | personenbezogen |
| `created_at` | intern |
| `expires_at` | intern |

## `access_platform_cutover_marks`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `kind` | intern |
| `account_id` | personenbezogen |
| `mode` | intern |
| `created_at` | intern |
| `expires_at` | intern |

## `categories`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `key` | öffentlich |
| `abbreviation` | öffentlich |
| `name` | öffentlich |
| `label` | öffentlich |
| `description` | öffentlich |
| `url` | öffentlich |
| `note` | intern |
| `color` | öffentlich |
| `sort_order` | öffentlich |
| `created_at` | intern |
| `updated_at` | intern |
| `lock_version` | intern |
| `deleted_at` | intern |
| `deleted_by_id` | intern |
| `review_interval_months` | intern |
| `sponsor_id` | intern |
| `origin` | intern |

## `category_translations`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `category_id` | intern |
| `locale` | öffentlich |
| `name` | öffentlich |
| `label` | öffentlich |
| `description` | öffentlich |
| `created_at` | intern |
| `updated_at` | intern |

## `data_changes`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `event_id` | intern |
| `subject_type` | intern |
| `subject_id` | intern |
| `organization_id` | intern |
| `action` | intern |
| `changes` | intern |
| `actor_type` | intern |
| `actor_id` | intern |
| `actor_label` | personenbezogen |
| `source` | intern |
| `transaction_id` | intern |
| `request_id` | intern |
| `schema_version` | intern |
| `occurred_at` | intern |

## `duplicate_decisions`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `signature` | intern |
| `match_type` | intern |
| `value` | intern |
| `term_ids` | intern |
| `decided_by_id` | intern |
| `created_at` | intern |

## `import_batches`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `imported_by_id` | intern |
| `user_label` | personenbezogen |
| `file_name` | intern |
| `format_version` | intern |
| `rows` | intern |
| `created_count` | intern |
| `updated_count` | intern |
| `error_count` | intern |
| `errors` | intern |
| `created_at` | intern |

## `organization_invitations`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `organization_id` | intern |
| `email` | personenbezogen |
| `invited_by_id` | intern |
| `expires_at` | intern |
| `created_at` | intern |

## `organization_join_requests`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `organization_id` | intern |
| `user_id` | intern |
| `created_at` | intern |

## `organization_members`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `organization_id` | intern |
| `user_id` | intern |
| `role` | intern |
| `status` | intern |
| `is_role_granted` | intern |
| `created_at` | intern |
| `updated_at` | intern |
| `joined_via` | intern |
| `notice_shown_at` | intern |
| `admin_dormant_at` | intern |

## `organizations`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `platform_id` | intern |
| `name` | intern |
| `created_by_id` | intern |
| `created_at` | intern |
| `updated_at` | intern |
| `entra_tenant_id` | intern |
| `lock_version` | intern |
| `deleted_at` | intern |
| `deleted_by_id` | intern |
| `email_domain` | intern |
| `is_domain_auto_join` | intern |
| `is_domain_suggestion` | intern |
| `verified_at` | intern |
| `locked_at` | intern |

## `proposal_events`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `event_id` | intern |
| `proposal_id` | intern |
| `event_type` | intern |
| `actor_id` | intern |
| `actor_label` | personenbezogen |
| `is_by_author` | intern |
| `message` | personenbezogen |
| `details` | intern |
| `created_at` | intern |

## `proposals`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `number` | intern |
| `proposal_type` | intern |
| `term_id` | intern |
| `base_revision` | intern |
| `changes` | intern |
| `reason` | personenbezogen |
| `status` | intern |
| `author_id` | intern |
| `service_account_id` | intern |
| `organization_id` | intern |
| `author_label` | personenbezogen |
| `result_term_id` | intern |
| `result_revision` | intern |
| `resolved_at` | intern |
| `created_at` | intern |
| `lock_version` | intern |
| `updated_at` | intern |

## `publication_releases`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `term_id` | intern |
| `action` | öffentlich |
| `checksum` | öffentlich |
| `term_count` | öffentlich |
| `published_by_id` | intern |
| `created_at` | intern |

## `role_requests`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `user_id` | intern |
| `role` | intern |
| `reason` | personenbezogen |
| `status` | intern |
| `decided_by_id` | intern |
| `decided_at` | intern |
| `decision_note` | personenbezogen |
| `created_at` | intern |
| `updated_at` | intern |

## `mail_log`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `created_at` | intern |
| `kind` | intern |
| `recipient` | personenbezogen |
| `status` | intern |
| `mailer` | intern |
| `error` | intern |

## `mail_connections`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `name` | intern |
| `provider` | intern |
| `is_default` | intern |
| `is_active` | intern |
| `host` | intern |
| `port` | intern |
| `encryption` | intern |
| `username` | personenbezogen |
| `tenant_id` | intern |
| `client_id` | intern |
| `credentials` | geheim |
| `from_address` | personenbezogen |
| `from_name` | personenbezogen |
| `reply_to` | personenbezogen |
| `signature` | personenbezogen |
| `signature_format` | intern |
| `verified_at` | intern |
| `created_at` | intern |
| `created_by_id` | intern |
| `updated_at` | intern |
| `updated_by_id` | intern |
| `lock_version` | intern |

## `api_idempotency_keys`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `service_account_id` | intern |
| `idempotency_key` | intern |
| `scope` | intern |
| `request_hash` | intern |
| `response_status` | intern |
| `response_body` | intern |
| `created_at` | intern |

## `received_events`

| Spalte | Klasse |
| --- | --- |
| `event_id` | intern |
| `type` | intern |
| `source` | intern |
| `received_at` | intern |

## `role_permissions`

| Spalte | Klasse |
| --- | --- |
| `role_id` | intern |
| `permission` | intern |

## `roles`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `key` | intern |
| `name` | intern |
| `description` | intern |
| `is_system` | intern |
| `sort_order` | intern |
| `created_at` | intern |
| `updated_at` | intern |

## `search_misses`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `query` | intern |
| `count` | intern |
| `first_seen_at` | intern |
| `last_seen_at` | intern |

## `service_account_audit`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `event_id` | intern |
| `service_account_id` | intern |
| `token_id` | intern |
| `actor_id` | intern |
| `organization_id` | intern |
| `actor_label` | personenbezogen |
| `action` | intern |
| `details` | intern |
| `result` | intern |
| `created_at` | intern |

## `service_account_audit_holds`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `organization_id` | intern |
| `security_hold_id` | intern |
| `service_account_audit_id` | intern |
| `created_at` | intern |
| `updated_at` | intern |

## `service_account_tokens`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `service_account_id` | intern |
| `name` | intern |
| `token_hash` | geheim |
| `prefix` | intern |
| `expires_at` | intern |
| `last_used_at` | intern |
| `revoked_at` | intern |
| `created_at` | intern |
| `updated_at` | intern |

## `service_accounts`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `name` | intern |
| `purpose` | intern |
| `responsible_user_id` | intern |
| `organization_id` | intern |
| `status` | intern |
| `scopes` | intern |
| `responsible_lost_at` | intern |
| `responsible_proposed_id` | intern |
| `responsible_proposed_at` | intern |
| `responsible_proposed_as_deputy` | intern |
| `responsible_locked_since` | intern |
| `responsible_lock_ended_at` | intern |
| `rests_since` | intern |
| `deputy_user_id` | intern |
| `created_at` | intern |
| `updated_at` | intern |

## `sync_peers`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `name` | intern |
| `url` | intern |
| `token` | geheim |
| `remote_role` | intern |
| `base` | intern |
| `last_pulled_at` | intern |
| `last_pushed_at` | intern |
| `last_result` | intern |
| `created_by_id` | intern |
| `created_at` | intern |
| `updated_at` | intern |

## `settings`

| Spalte | Klasse |
| --- | --- |
| `key` | intern |
| `value` | intern |
| `updated_by_id` | intern |
| `updated_at` | intern |

## `security_events`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `event_id` | intern |
| `occurred_at` | intern |
| `organization_id` | intern |
| `action` | intern |
| `actor_type` | intern |
| `actor_id` | intern |
| `actor_ref` | intern |
| `reason` | personenbezogen |
| `details` | intern |
| `request_id` | intern |
| `previous_hash` | intern |
| `hash` | intern |
| `target_type` | intern |
| `target_id` | intern |
| `target_ref` | intern |
| `result` | intern |
| `hash_version` | intern |
| `erased_at` | intern |
| `erasable_value` | personenbezogen |
| `erasable_salt` | intern |
| `actor_salt` | intern |
| `target_salt` | intern |

## `security_holds`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `organization_id` | intern |
| `kind` | intern |
| `case_ref` | personenbezogen |
| `responsible_id` | personenbezogen |
| `review_on` | intern |
| `released_at` | intern |
| `created_at` | intern |
| `updated_at` | intern |

## `security_hold_entries`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `organization_id` | intern |
| `security_hold_id` | intern |
| `security_event_id` | intern |
| `forget_mode` | intern |
| `clear_erasable` | intern |
| `created_at` | intern |
| `updated_at` | intern |

## `security_closed_organizations`

| Spalte | Klasse |
| --- | --- |
| `organization_id` | intern |
| `instruction` | intern |
| `case_ref` | intern |
| `instructed_at` | intern |
| `closed_at` | intern |
| `settled_at` | intern |

## `command_requests`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `command` | intern |
| `step` | intern |
| `organization_id` | intern |
| `account` | personenbezogen |
| `reference` | intern |
| `requested_by` | personenbezogen |
| `request_key` | personenbezogen |
| `created_at` | intern |
| `expires_at` | intern |

## `security_hold_requests`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `organization_id` | intern |
| `security_hold_id` | intern |
| `step` | intern |
| `state` | intern |
| `payload` | personenbezogen |
| `requested_by_id` | personenbezogen |
| `decided_by_id` | personenbezogen |
| `decided_at` | intern |
| `created_at` | intern |
| `updated_at` | intern |

## `security_target_ends`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `target_type` | intern |
| `target_id` | intern |
| `ended_at` | intern |
| `created_at` | intern |
| `updated_at` | intern |

## `source_translations`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `source_id` | intern |
| `locale` | öffentlich |
| `name` | öffentlich |
| `label` | öffentlich |
| `description` | öffentlich |
| `created_at` | intern |
| `updated_at` | intern |

## `sources`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `key` | öffentlich |
| `abbreviation` | öffentlich |
| `name` | öffentlich |
| `label` | öffentlich |
| `description` | öffentlich |
| `url` | öffentlich |
| `note` | intern |
| `color` | öffentlich |
| `sort_order` | öffentlich |
| `created_at` | intern |
| `updated_at` | intern |
| `lock_version` | intern |
| `deleted_at` | intern |
| `deleted_by_id` | intern |
| `is_watched` | intern |
| `watch_hash` | intern |
| `watch_checked_at` | intern |
| `watch_changed_at` | intern |
| `origin` | intern |
| `watch_status` | intern |

## `term_aliases`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `term_id` | intern |
| `alias` | öffentlich |
| `alias_type` | öffentlich |
| `locale` | öffentlich |

## `term_candidates`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `word` | intern |
| `normalized` | intern |
| `kind` | intern |
| `channel` | intern |
| `term_id` | intern |
| `count` | intern |
| `first_url` | intern |
| `last_url` | intern |
| `comments` | personenbezogen |
| `status` | intern |
| `reason` | intern |
| `result_term_id` | intern |
| `reported_by_id` | intern |
| `decided_by_id` | intern |
| `decided_at` | intern |
| `last_seen_at` | intern |
| `created_at` | intern |
| `updated_at` | intern |
| `long_form` | intern |
| `evidence` | intern |
| `channels` | intern |
| `researched_at` | intern |

## `term_categories`

| Spalte | Klasse |
| --- | --- |
| `term_id` | intern |
| `category_id` | intern |

## `term_links`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `term_id` | intern |
| `url` | öffentlich |
| `title` | öffentlich |
| `sort_order` | öffentlich |

## `term_organization_overrides`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `organization_id` | intern |
| `term_id` | intern |
| `abbreviation_override` | intern |
| `name_override` | intern |
| `short_description_override` | intern |
| `description_override` | intern |
| `aliases_override` | intern |
| `updated_by_id` | intern |
| `created_at` | intern |
| `updated_at` | intern |

## `term_publication_events`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `event_id` | intern |
| `term_id` | intern |
| `action` | öffentlich |
| `revision` | öffentlich |
| `publication_release_id` | intern |
| `merged_into_id` | intern |
| `actor_type` | intern |
| `actor_label` | personenbezogen |
| `actor_id` | intern |
| `created_at` | intern |

## `term_relations`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `term_id` | intern |
| `related_term_id` | intern |
| `relation_type` | öffentlich |
| `created_at` | intern |
| `updated_at` | intern |

## `term_revisions`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `term_id` | intern |
| `revision` | öffentlich |
| `change_type` | intern |
| `snapshot` | öffentlich |
| `change_set` | intern |
| `actor_type` | intern |
| `context` | intern |
| `author_id` | intern |
| `author_label` | personenbezogen |
| `approved_by_id` | intern |
| `published_at` | öffentlich |
| `created_at` | intern |

## `term_sources`

| Spalte | Klasse |
| --- | --- |
| `term_id` | intern |
| `source_id` | intern |
| `retrieved_on` | intern |
| `note` | intern |
| `evidence` | intern |

## `term_translations`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `term_id` | intern |
| `locale` | öffentlich |
| `abbreviation` | öffentlich |
| `name` | öffentlich |
| `short_description` | öffentlich |
| `description` | öffentlich |
| `created_at` | intern |
| `updated_at` | intern |

## `term_user_overrides`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `term_id` | intern |
| `user_id` | intern |
| `abbreviation_override` | personenbezogen |
| `name_override` | personenbezogen |
| `short_description_override` | personenbezogen |
| `description_override` | personenbezogen |
| `aliases_override` | personenbezogen |
| `approved_organization_id` | intern |
| `approved_by_id` | intern |
| `approved_at` | intern |
| `created_at` | intern |
| `updated_at` | intern |

## `terms`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `slug` | öffentlich |
| `code` | öffentlich |
| `official_abbreviation` | öffentlich |
| `official_name` | öffentlich |
| `short_description` | öffentlich |
| `description` | öffentlich |
| `note` | intern |
| `url` | öffentlich |
| `status` | öffentlich |
| `is_active` | öffentlich |
| `valid_from` | öffentlich |
| `valid_until` | öffentlich |
| `revision` | öffentlich |
| `published_revision_id` | intern |
| `merged_into_id` | intern |
| `merged_at` | öffentlich |
| `created_at` | intern |
| `updated_at` | intern |
| `lock_version` | intern |
| `research_basis` | öffentlich |
| `reviewed_at` | öffentlich |
| `reviewed_by_id` | intern |
| `review_due_at` | intern |
| `origin` | intern |
| `master_revision` | intern |
| `synced_at` | intern |
| `is_hidden` | intern |

## `usage_counts`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `day` | intern |
| `channel` | intern |
| `metric` | intern |
| `subject` | intern |
| `count` | intern |

## `user_audit`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `event_id` | intern |
| `actor_id` | intern |
| `actor_label` | personenbezogen |
| `target_user_id` | intern |
| `target_role_id` | intern |
| `action` | intern |
| `old_values` | personenbezogen |
| `new_values` | personenbezogen |
| `result` | intern |
| `created_at` | intern |

## `auth_mode_changes`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `mode` | intern |
| `provider` | intern |
| `reason` | intern |
| `changed_at` | intern |

## `federation_logout_marks`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `kind` | intern |
| `key_hash` | personenbezogen |
| `logged_out_at` | personenbezogen |
| `expires_at` | intern |

## `ident_reconciliation_marks`

| Spalte | Klasse |
| --- | --- |
| `confirmed_by_ids` | personenbezogen |
| `id` | intern |
| `account_id` | intern |
| `organization_id` | personenbezogen |
| `status` | personenbezogen |
| `state_id` | intern |
| `run_id` | intern |
| `first_seen_at` | personenbezogen |
| `recount` | intern |
| `created_at` | intern |
| `updated_at` | intern |

## `ident_reconciliation_runs`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `started_at` | intern |
| `finished_at` | intern |
| `mandatory` | intern |
| `result` | intern |
| `reason` | intern |
| `state_id` | intern |
| `pairs` | intern |
| `active` | intern |
| `unassigned` | intern |
| `removed` | intern |
| `unknown` | intern |
| `new_unknown` | intern |
| `new_removed` | intern |
| `only_unknown` | intern |
| `declined` | intern |
| `declined_unknown` | intern |
| `suspended` | intern |
| `released` | intern |
| `executed` | intern |
| `failed` | intern |
| `without_membership` | intern |
| `held_counts` | intern |
| `decision` | intern |
| `decided_at` | intern |

## `ident_reconciliation_settings`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `unknown_count` | intern |
| `unknown_percent` | intern |
| `removed_count` | intern |
| `removed_percent` | intern |
| `restore_pending_at` | intern |
| `created_at` | intern |
| `updated_at` | intern |

## `identity_link_blocks`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `account_id` | intern |
| `issuer` | intern |
| `blocked_at` | intern |
| `released_until` | intern |
| `triggered_by_ids` | personenbezogen |
| `unclear_since` | intern |
| `involved_ids` | personenbezogen |
| `released_to_id` | intern |

## `account_factor_resets`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `organization_id` | intern |
| `account_id` | intern |
| `status` | intern |
| `requested_by_id` | intern |
| `confirmed_by_id` | intern |
| `token_hash` | geheim |
| `code_hash` | geheim |
| `attempts` | intern |
| `reset_at` | personenbezogen |
| `expires_at` | intern |
| `created_at` | intern |
| `updated_at` | intern |

## `identity_link_requests`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `issuer` | intern |
| `identity_key` | personenbezogen |
| `code_key` | personenbezogen |
| `account_id` | intern |
| `target_id` | intern |
| `decision` | intern |
| `requested_at` | personenbezogen |
| `expires_at` | intern |

## `identity_link_block_identities`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `account_id` | intern |
| `issuer` | intern |
| `identity_key` | personenbezogen |
| `expires_at` | intern |

## `identity_links`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `issuer` | intern |
| `subject` | personenbezogen |
| `account_id` | intern |
| `tenant_id` | intern |
| `object_id` | personenbezogen |
| `linked_at` | intern |

## `user_identities`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `user_id` | intern |
| `provider` | intern |
| `issuer` | personenbezogen |
| `subject` | personenbezogen |
| `entra_tenant_id` | personenbezogen |
| `last_used_at` | personenbezogen |
| `created_at` | intern |
| `updated_at` | intern |

## `user_roles`

| Spalte | Klasse |
| --- | --- |
| `user_id` | intern |
| `role_id` | intern |

## `users`

| Spalte | Klasse |
| --- | --- |
| `id` | intern |
| `platform_id` | intern |
| `is_processing_restricted` | intern |
| `emergency_number` | intern |
| `restriction_case_ref` | personenbezogen |
| `restriction_started_at` | personenbezogen |
| `restriction_review_on` | intern |
| `restriction_grace_until` | intern |
| `restriction_grace_left_days` | intern |
| `name` | personenbezogen |
| `first_name` | personenbezogen |
| `last_name` | personenbezogen |
| `email` | personenbezogen |
| `email_verified_at` | personenbezogen |
| `password` | geheim |
| `has_password` | intern |
| `remember_token` | geheim |
| `two_factor_secret` | geheim |
| `two_factor_recovery_codes` | geheim |
| `two_factor_confirmed_at` | intern |
| `two_factor_last_step` | intern |
| `status` | intern |
| `blocked_at` | personenbezogen |
| `blocked_reason` | personenbezogen |
| `deletion_scheduled_at` | intern |
| `deletion_scheduled_by_id` | intern |
| `is_from_ident` | intern |
| `ident_blocked_at` | personenbezogen |
| `ident_ended_at` | personenbezogen |
| `ident_last_ended_at` | personenbezogen |
| `organization_founding_blocked_until` | intern |
| `community_name` | personenbezogen |
| `function` | personenbezogen |
| `institution_type` | intern |
| `institution_name` | personenbezogen |
| `institution_kind` | intern |
| `is_unified_municipality` | intern |
| `last_login_on` | personenbezogen |
| `privacy_notice_version` | intern |
| `privacy_notice_acknowledged_at` | personenbezogen |
| `inactivity_notice_sent_at` | personenbezogen |
| `moderator_notice_seen_at` | intern |
| `has_news_opt_in` | personenbezogen |
| `news_answered_at` | personenbezogen |
| `created_at` | intern |
| `updated_at` | intern |
