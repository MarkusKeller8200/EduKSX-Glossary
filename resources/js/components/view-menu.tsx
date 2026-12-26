import { ChevronDown, RotateCcw, SlidersHorizontal } from '@eduksx/ui/lucide';
import { Popover, ToggleGroup } from '@eduksx/ui';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';
import { Label } from '@/components/ui/label';

/** Sortierung im Ansichtsmenü: Spalte und Richtung, `null` ohne */
export type GridSort = { id: string; desc: boolean } | null;

export type ViewLayout = 'table' | 'bars' | 'cards';

/**
 * Ein Bedienelement für Darstellung (Tabelle/Balken/Kacheln), Gruppierung und Sortierung mit «Ansicht zurücksetzen»
 * (#143, nach dem Glossar im Intranet, dort als einzelne Menüs). Zeigt im Knopf, was von der Vorgabe abweicht.
 */
export default function ViewMenu({
    layout,
    onLayout,
    groups,
    group,
    onGroup,
    sorts,
    sort,
    onSort,
    changed,
    onReset,
}: {
    layout: ViewLayout;
    onLayout: (layout: ViewLayout) => void;
    groups: { value: string; label: string }[];
    group: string;
    onGroup: (group: string) => void;
    sorts: { id: string; label: string }[];
    sort: GridSort;
    onSort: (sort: GridSort) => void;
    /** weicht von der Vorgabe ab */
    changed: boolean;
    onReset: () => void;
}) {
    const groupLabel = groups.find((g) => g.value === group)?.label;
    const sortLabel = sorts.find((s) => s.id === sort?.id)?.label;
    const summary = [
        layout === 'cards' ? 'Kacheln' : layout === 'bars' ? 'Balken' : null,
        group ? `gruppiert: ${groupLabel}` : null,
        sortLabel ? `${sortLabel} ${sort?.desc ? '↓' : '↑'}` : null,
    ]
        .filter(Boolean)
        .join(' · ');

    return (
        <Popover
            label="Ansicht"
            trigger={
                <Button
                    variant="outline"
                    aria-label={`Ansicht${summary ? `: ${summary}` : ''}`}
                >
                    <SlidersHorizontal aria-hidden />
                    Ansicht
                    {summary ? (
                        <span className="hidden max-w-56 truncate text-xs font-normal text-muted-foreground sm:inline">
                            {summary}
                        </span>
                    ) : null}
                    <ChevronDown aria-hidden className="opacity-60" />
                </Button>
            }
        >
            <div className="grid gap-4">
                <div className="grid justify-items-start gap-1.5">
                    <span aria-hidden className="font-medium">
                        Darstellung
                    </span>
                    <ToggleGroup
                        label="Darstellung"
                        value={layout}
                        onChange={onLayout}
                        options={[
                            { value: 'table', label: 'Tabelle' },
                            { value: 'bars', label: 'Balken' },
                            { value: 'cards', label: 'Kacheln' },
                        ]}
                    />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="ansicht-gruppe">Gruppierung</Label>
                    <NativeSelect
                        id="ansicht-gruppe"
                        value={group}
                        onChange={(e) => onGroup(e.target.value)}
                    >
                        {groups.map((g) => (
                            <option key={g.value || 'keine'} value={g.value}>
                                {g.label}
                            </option>
                        ))}
                    </NativeSelect>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="ansicht-sortierung">Sortierung</Label>
                    <NativeSelect
                        id="ansicht-sortierung"
                        value={sort?.id ?? ''}
                        onChange={(e) =>
                            onSort(
                                e.target.value
                                    ? {
                                          id: e.target.value,
                                          desc: sort?.desc ?? false,
                                      }
                                    : null,
                            )
                        }
                    >
                        <option value="">keine</option>
                        {sorts.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.label}
                            </option>
                        ))}
                    </NativeSelect>
                    {sort ? (
                        <ToggleGroup
                            label="Reihenfolge"
                            className="mt-1 justify-self-start"
                            value={sort.desc ? 'desc' : 'asc'}
                            onChange={(v) =>
                                onSort({ id: sort.id, desc: v === 'desc' })
                            }
                            options={[
                                { value: 'asc', label: 'aufsteigend' },
                                { value: 'desc', label: 'absteigend' },
                            ]}
                        />
                    ) : null}
                </div>
                <Button
                    variant="outline"
                    size="sm"
                    disabled={!changed}
                    onClick={onReset}
                >
                    <RotateCcw aria-hidden /> Ansicht zurücksetzen
                </Button>
            </div>
        </Popover>
    );
}
