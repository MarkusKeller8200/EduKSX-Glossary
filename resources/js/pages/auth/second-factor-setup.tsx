import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import QrCode from '@/components/qr-code';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/** Neuen zweiten Faktor einrichten (#894): Seite des Links, nachdem die Benutzerverwaltung ihn zurückgesetzt hat. Nennt nie das Konto. */
export default function SecondFactorSetup({
    aktion,
    braucht,
    schluessel,
    uri,
}: {
    aktion: string;
    braucht: 'password' | 'code';
    schluessel: string;
    uri: string;
}) {
    const form = useForm({ nachweis: '', code: '' });
    const mitCode = braucht === 'code';
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(aktion, { onFinish: () => form.reset() });
    };

    return (
        <>
            <Head title="Neuen zweiten Faktor einrichten" />
            <div className="mx-auto max-w-md text-sm">
                <h1 className="text-2xl font-semibold tracking-tight">
                    Neuen zweiten Faktor einrichten
                </h1>
                <p className="mt-1 text-muted-foreground">
                    Ihr bisheriger zweiter Faktor gilt nicht mehr. Richten Sie
                    mit einer Authenticator-App einen neuen ein; danach können
                    Sie sich wieder anmelden.
                </p>
                <form onSubmit={submit}>
                    <ol className="mt-6 list-decimal space-y-4 pl-6">
                        <li>
                            In der App ein neues Konto hinzufügen und diesen
                            QR-Code scannen:
                            <div className="mt-2">
                                <QrCode
                                    value={uri}
                                    label="QR-Code für die Authenticator-App"
                                />
                            </div>
                            <p className="mt-2">
                                Oder den Schlüssel von Hand eingeben (Typ:
                                zeitbasiert):
                            </p>
                            <p
                                className="mt-2 rounded-md bg-muted px-3 py-2 font-mono text-base tracking-wider break-words"
                                translate="no"
                            >
                                {schluessel}
                            </p>
                        </li>
                        <li>
                            <Label htmlFor="nachweis">
                                {mitCode
                                    ? 'Code, den Sie persönlich erhalten haben'
                                    : 'Passwort Ihres Kontos'}
                            </Label>
                            <Input
                                id="nachweis"
                                className="mt-2"
                                type={mitCode ? 'text' : 'password'}
                                autoComplete={
                                    mitCode ? 'off' : 'current-password'
                                }
                                required
                                value={form.data.nachweis}
                                onChange={(e) =>
                                    form.setData('nachweis', e.target.value)
                                }
                                aria-invalid={
                                    form.errors.nachweis ? true : undefined
                                }
                                aria-describedby={
                                    form.errors.nachweis
                                        ? 'nachweis_fehler'
                                        : undefined
                                }
                            />
                            <InputError
                                id="nachweis_fehler"
                                message={form.errors.nachweis}
                            />
                        </li>
                        <li>
                            <Label htmlFor="code">
                                Sechsstelliger Code aus der App
                            </Label>
                            <Input
                                id="code"
                                className="mt-2"
                                inputMode="numeric"
                                autoComplete="one-time-code"
                                required
                                value={form.data.code}
                                onChange={(e) =>
                                    form.setData('code', e.target.value)
                                }
                                aria-invalid={
                                    form.errors.code ? true : undefined
                                }
                                aria-describedby={
                                    form.errors.code ? 'code_fehler' : undefined
                                }
                            />
                            <InputError
                                id="code_fehler"
                                message={form.errors.code}
                            />
                        </li>
                    </ol>
                    <Button
                        type="submit"
                        className="mt-6 w-full"
                        disabled={form.processing}
                    >
                        Einrichten
                    </Button>
                </form>
            </div>
        </>
    );
}
