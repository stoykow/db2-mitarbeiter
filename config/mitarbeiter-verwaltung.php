<?php
declare(strict_types=1);

function mitarbeiterFormularwerte(array $eingabe): array
{
    // Nur diese Felder dürfen aus dem Formular übernommen werden.
    $felder = [
        'mitarbeiter_nummer', 'vorname', 'nachname', 'abteilung',
        'eintritts_datum', 'austritts_datum', 'gehalt', 'stundenlohn',
        'wochenstunden', 'vorgesetzter_id',
    ];
    $werte = [];
    foreach ($felder as $feld) {
        $wert = $eingabe[$feld] ?? '';
        $werte[$feld] = is_string($wert) || is_int($wert) ? trim((string) $wert) : '';
    }

    return $werte;
}

function speichereMitarbeiter(PDO $db, array $werte, ?int $id): void
{
    foreach (['vorname', 'nachname', 'abteilung'] as $feld) {
        if (preg_match('/\A[^\p{Cc}]{1,50}\z/u', $werte[$feld]) !== 1) {
            throw new DomainException('Vorname, Nachname und Abteilung brauchen je 1 bis 50 Zeichen.');
        }
    }
    if (preg_match('/\A[^\p{Cc}]{1,20}\z/u', $werte['mitarbeiter_nummer']) !== 1) {
        throw new DomainException('Die Mitarbeiternummer braucht 1 bis 20 Zeichen.');
    }

    foreach (['eintritts_datum', 'austritts_datum'] as $feld) {
        $wert = $werte[$feld];
        if ($feld === 'austritts_datum' && $wert === '') {
            $werte[$feld] = null;
            continue;
        }
        if (!preg_match('/\A([1-9]\d{3})-(\d{2})-(\d{2})\z/', $wert, $teile)
            || !checkdate((int) $teile[2], (int) $teile[3], (int) $teile[1])) {
            throw new DomainException('Prüfe das Eintrittsdatum und das optionale Austrittsdatum.');
        }
    }
    if ($werte['austritts_datum'] !== null && $werte['austritts_datum'] < $werte['eintritts_datum']) {
        throw new DomainException('Das Austrittsdatum darf frühestens am Eintrittsdatum liegen.');
    }

    // Ein leeres optionales Zahlenfeld wird als NULL gespeichert.
    foreach (['gehalt' => 8, 'stundenlohn' => 5] as $feld => $stellen) {
        $wert = str_replace(',', '.', $werte[$feld]);
        if ($wert !== '' && !preg_match('/\A\d{1,' . $stellen . '}(?:\.\d{1,2})?\z/', $wert)) {
            throw new DomainException('Gehalt und Stundenlohn brauchen gültige Beträge mit höchstens zwei Nachkommastellen.');
        }
        $werte[$feld] = $wert === '' ? null : $wert;
    }
    $stunden = $werte['wochenstunden'];
    $werte['wochenstunden'] = $stunden === '' ? null : filter_var(
        $stunden, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 168]]
    );
    if ($werte['wochenstunden'] === false) {
        throw new DomainException('Die Wochenstunden müssen eine ganze Zahl zwischen 0 und 168 sein.');
    }

    $vorgesetzter = $werte['vorgesetzter_id'];
    $werte['vorgesetzter_id'] = $vorgesetzter === '' ? null : filter_var(
        $vorgesetzter, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]
    );
    if ($werte['vorgesetzter_id'] === false
        || ($id !== null && $werte['vorgesetzter_id'] === $id)) {
        throw new DomainException('Wähle eine andere Person als Vorgesetzten aus.');
    }

    if ($id === null) {
        // Platzhalter halten die Daten aus dem Formular vom SQL-Befehl getrennt.
        $befehl = $db->prepare(<<<'SQL'
            INSERT INTO mitarbeiter (
                mitarbeiter_nummer, vorname, nachname, abteilung, eintritts_datum,
                austritts_datum, gehalt, stundenlohn, wochenstunden, vorgesetzter_id
            ) VALUES (
                :mitarbeiter_nummer, :vorname, :nachname, :abteilung, :eintritts_datum,
                :austritts_datum, :gehalt, :stundenlohn, :wochenstunden, :vorgesetzter_id
            )
            SQL
        );
        $befehl->execute($werte);
        return;
    }

    $befehl = $db->prepare(<<<'SQL'
        UPDATE mitarbeiter SET
            mitarbeiter_nummer = :mitarbeiter_nummer,
            vorname = :vorname, nachname = :nachname, abteilung = :abteilung,
            eintritts_datum = :eintritts_datum, austritts_datum = :austritts_datum,
            gehalt = :gehalt, stundenlohn = :stundenlohn, wochenstunden = :wochenstunden,
            vorgesetzter_id = :vorgesetzter_id
        WHERE id = :id AND ist_geloescht = FALSE
        SQL
    );
    $befehl->execute([...$werte, 'id' => $id]);
    if ($befehl->rowCount() === 0) {
        // Bei unveränderten Werten meldet UPDATE ebenfalls null geänderte Zeilen.
        $suche = $db->prepare('SELECT id FROM mitarbeiter WHERE id = ? AND ist_geloescht = FALSE');
        $suche->execute([$id]);
        if ($suche->fetchColumn() === false) {
            throw new DomainException('Dieser Eintrag ist inzwischen nicht mehr aktiv.');
        }
    }
}
