import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Alert, Card, CardContent } from '@eduksx/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/**
 * Anmeldung lokaler Konten (DEC-014). «Passwort vergessen» mit eingerichtetem Mailversand, «Konto erstellen» bei
 * offener Registrierung (#41, #402).
 */
export default function Login({
    registrierung,
    passwortVergessen,
    microsoft,
    ident,
    identFehler,
    identGrund,
    identAnderesKonto = null,
}: {
    registrierung: boolean;
    passwortVergessen: boolean;
    microsoft: boolean;
    ident: boolean;
    identFehler: boolean;
    /** Grund, wenn die Verknüpfung ruht */
    identGrund: string | null;
    /** Adresse zur Kontoauswahl bei EduKSX-Ident, wenn das Konto dort hier nicht gilt */
    identAnderesKonto?: string | null;
}) {
    const form = useForm({ email: '', password: '' });
    const { flash } = usePage().props;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/anmelden', { onFinish: () => form.reset('password') });
    };

    return (
        <>
            <Head title="Anmelden" />
            <Card className="mx-auto max-w-md">
                <CardContent>
                    <h1 className="text-2xl font-semibold tracking-tight">
                        Anmelden
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Lesen geht ohne Konto. Für weitere Funktionen melden Sie
                        sich an.
                    </p>
                    {flash.status ? (
                        <Alert className="mt-4" announce>
                            {flash.status}
                        </Alert>
                    ) : null}
                    {identFehler ? (
                        <Alert className="mt-4" variant="destructive" announce>
                            {identGrund ??
                                'Die Anmeldung mit EduKSX-Ident hat nicht geklappt. Bitte nochmals versuchen oder mit E-Mail und Passwort anmelden. Arbeiten Sie an mehreren Schulen, kann EduKSX-Ident Sie zurzeit nicht anmelden, solange dort keine Schule gewählt ist.'}
                            {/* volle Seitennavigation: Weiterleitung zum Anmeldedienst */}
                            {identAnderesKonto ? (
                                <a
                                    href={identAnderesKonto}
                                    className="mt-2 flex min-h-[24px] w-fit items-center font-medium underline underline-offset-4"
                                >
                                    Mit einem anderen Konto anmelden
                                </a>
                            ) : null}
                        </Alert>
                    ) : null}
                    <form
                        onSubmit={submit}
                        className="mt-6 space-y-4"
                        noValidate
                    >
                        <div className="space-y-2">
                            <Label htmlFor="email">E-Mail</Label>
                            <Input
                                id="email"
                                type="email"
                                autoComplete="username"
                                required
                                autoFocus
                                value={form.data.email}
                                onChange={(e) =>
                                    form.setData('email', e.target.value)
                                }
                                aria-invalid={
                                    form.errors.email ? true : undefined
                                }
                            />
                            <InputError message={form.errors.email} />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="password">Passwort</Label>
                            <Input
                                id="password"
                                type="password"
                                autoComplete="current-password"
                                required
                                value={form.data.password}
                                onChange={(e) =>
                                    form.setData('password', e.target.value)
                                }
                            />
                            <InputError message={form.errors.password} />
                        </div>
                        <Button
                            type="submit"
                            className="w-full"
                            disabled={form.processing}
                        >
                            Anmelden
                        </Button>
                        {passwortVergessen || registrierung ? (
                            <div className="flex flex-wrap justify-between gap-2 text-sm">
                                {passwortVergessen ? (
                                    <Link
                                        href="/passwort-vergessen"
                                        className="inline-flex min-h-[24px] items-center text-link underline-offset-4 hover:underline"
                                    >
                                        Passwort vergessen?
                                    </Link>
                                ) : (
                                    <span />
                                )}
                                {registrierung ? (
                                    <Link
                                        href="/registrieren"
                                        className="inline-flex min-h-[24px] items-center font-medium text-link underline-offset-4 hover:underline"
                                    >
                                        Konto erstellen
                                    </Link>
                                ) : null}
                            </div>
                        ) : null}
                    </form>
                    {ident || microsoft ? (
                        <div className="mt-4">
                            <div className="my-4 flex items-center gap-3 text-xs text-muted-foreground">
                                <span className="h-px flex-1 bg-border" />
                                oder
                                <span className="h-px flex-1 bg-border" />
                            </div>
                            <div className="grid gap-2">
                                {/* volle Seitennavigation: Weiterleitung zum Anmeldedienst */}
                                {ident ? (
                                    <Button
                                        asChild
                                        variant="outline"
                                        className="w-full"
                                    >
                                        <a href="/anmelden/extern/ident">
                                            Mit EduKSX-Ident anmelden
                                        </a>
                                    </Button>
                                ) : null}
                                {microsoft ? (
                                    <Button
                                        asChild
                                        variant="outline"
                                        className="w-full"
                                    >
                                        <a href="/anmelden/microsoft">
                                            Mit Microsoft anmelden
                                        </a>
                                    </Button>
                                ) : null}
                            </div>
                        </div>
                    ) : null}

                    {/* Was man angemeldet tun kann (#168) */}
                    <section className="mt-8 border-t border-border pt-6 text-sm">
                        <h2 className="font-semibold">
                            Mit einem Konto (Benutzer)
                        </h2>
                        <ul className="mt-2 list-disc space-y-1 pl-5 text-muted-foreground">
                            <li>
                                Begriffe und Korrekturen vorschlagen, Stand
                                verfolgen
                            </li>
                            <li>Exportieren: Excel, CSV, PDF und Markdown</li>
                            <li>
                                Organisation gründen oder beitreten und die
                                Darstellung der Organisation sehen
                            </li>
                            <li>
                                Eigene Texte zu Begriffen («Meine Darstellung»)
                                als Mitglied einer Organisation
                            </li>
                            <li>
                                Freiwillig: News zum Glossary (keine Werbung)
                            </li>
                        </ul>
                        <p className="mt-3 text-muted-foreground">
                            Für Organisations-Admins, Moderatoren, Admins und
                            Entwickler ist der zweite Faktor (App mit
                            Einmal-Codes) Pflicht; für Benutzer freiwillig.{' '}
                            <Link
                                href="/hilfe"
                                className="text-link underline underline-offset-4"
                            >
                                Hilfe
                            </Link>
                        </p>
                    </section>
                </CardContent>
            </Card>
        </>
    );
}
