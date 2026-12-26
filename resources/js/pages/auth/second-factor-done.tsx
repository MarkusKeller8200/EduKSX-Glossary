import { Head, Link } from '@inertiajs/react';
import { Alert } from '@eduksx/ui';
import { Button } from '@/components/ui/button';

/** Neuer zweiter Faktor steht (#894): Wiederherstellungscodes, nur dieses eine Mal. */
export default function SecondFactorDone({ codes }: { codes: string[] }) {
    return (
        <>
            <Head title="Zweiter Faktor eingerichtet" />
            <div className="mx-auto max-w-md">
                <h1 className="text-2xl font-semibold tracking-tight">
                    Zweiter Faktor eingerichtet
                </h1>
                <Alert
                    variant="warning"
                    className="mt-6"
                    announce
                    title="Wiederherstellungscodes"
                >
                    <p>
                        Jetzt ausdrucken oder im Passwort-Manager speichern.
                        Jeder Code gilt einmal, falls das Handy fehlt. Sie
                        werden nur dieses eine Mal angezeigt.
                    </p>
                    <ul className="mt-3 grid grid-cols-2 gap-1 font-mono text-sm">
                        {codes.map((c) => (
                            <li key={c}>{c}</li>
                        ))}
                    </ul>
                </Alert>
                <Button className="mt-6 w-full" asChild>
                    <Link href="/anmelden">Zur Anmeldung</Link>
                </Button>
            </div>
        </>
    );
}
