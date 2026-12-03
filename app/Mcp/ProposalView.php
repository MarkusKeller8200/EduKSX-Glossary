<?php

namespace App\Mcp;

use App\Models\Proposal;
use App\Models\Term;

/** Vorschläge und Begriffe für die Werkzeuge mit Token (#491), gleiche Felder wie die API v1. */
final class ProposalView
{
    /** @return array<string, mixed> */
    public static function of(Proposal $proposal): array
    {
        return [
            'id' => $proposal->id,
            'number' => $proposal->number,
            'kind' => $proposal->proposal_type,
            'term_id' => $proposal->term_id,
            'base_revision' => $proposal->base_revision,
            'changes' => $proposal->changes,
            'status' => $proposal->status,
            'status_label' => Proposal::STATUS[$proposal->status] ?? $proposal->status,
            'created_at' => $proposal->created_at?->toIso8601ZuluString(),
            'resolved_at' => $proposal->resolved_at?->toIso8601ZuluString(),
        ];
    }

    /**
     * Begriff für Korrekturen: veröffentlicht nach ID oder Slug, Entwürfe nur nach ID (#588); nie zusammengeführte.
     */
    public static function findForChange(string $reference): ?Term
    {
        $term = Term::query()->published()->whereNull('merged_into_id')->idOrSlug($reference)->first();
        if ($term === null && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $reference) === 1) {
            $term = Term::query()->whereKey($reference)->whereNull('merged_into_id')->first();
        }

        return $term;
    }
}
