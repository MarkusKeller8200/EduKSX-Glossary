/** Platzhalter für ein Feld mit Personendaten in Protokollen, wenn das Recht dazu fehlt (#766). */
export default function PersonAusgeblendet() {
    return (
        <span
            className="text-muted-foreground"
            title="Sichtbar nur mit dem Recht «Personen in Protokollen der Administration sehen»"
        >
            ausgeblendet
        </span>
    );
}
