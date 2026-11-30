<?php
declare(strict_types=1);

// Die Dateien unter config laden die Einstellungen und bereiten die Tabellen vor.
$config = require dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/bootstrap.php';
require_once dirname(__DIR__) . '/config/mitarbeiter-verwaltung.php';

// Das Cookie ordnet den Browser einer Sitzung auf dem Server zu.
header('Cache-Control: no-store');
session_start([
    'use_strict_mode' => true,
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);

// Daten aus dem Formular oder aus der Datenbank sollen als Text erscheinen.
function html(string $wert): string
{
    return htmlspecialchars($wert, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function weiterZurStartseite(): never
{
    header('Location: ./', true, 303);
    exit;
}

// Diese zufällige Zeichenfolge verknüpft das Formular mit der aktuellen Sitzung.
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$benutzername = '';
$meldung = '';
$hinweis = $_SESSION['hinweis'] ?? '';
unset($_SESSION['hinweis']);
$profil = null;
$bereit = false;
$verwaltung = false;
$mitarbeiter = [];
$archiv = [];
$formular = null;
$bearbeitenId = null;

try {
    $db = starteDatenbank($config);
    $bereit = true;

    if (isset($_SESSION['konto_id'])) {
        // Das Profil und die Rolle werden aus der aktuellen Datenbankzeile gelesen.
        $suche = $db->prepare(<<<'SQL'
            SELECT m.id, m.mitarbeiter_nummer, m.vorname, m.nachname,
                   m.abteilung, m.eintritts_datum, k.benutzername,
                   CONCAT(v.vorname, ' ', v.nachname) AS vorgesetzter
            FROM mitarbeiter_konto AS k
            JOIN mitarbeiter AS m ON m.id = k.mitarbeiter_id
            LEFT JOIN mitarbeiter AS v ON v.id = m.vorgesetzter_id
            WHERE k.id = ? AND m.ist_geloescht = FALSE
            SQL
        );
        $suche->execute([$_SESSION['konto_id']]);
        $profil = $suche->fetch() ?: null;
        if ($profil === null) {
            unset($_SESSION['konto_id']);
        }
        // Im Labor darf das Demokonto die Mitarbeiterliste verwalten.
        $verwaltung = ($profil['benutzername'] ?? null) === 'demo';
    }

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $token = $_POST['csrf'] ?? '';
        $aktion = $_POST['aktion'] ?? '';

        if (!is_string($token) || !hash_equals($_SESSION['csrf'], $token)) {
            http_response_code(400);
            $meldung = 'Deine Sitzung ist abgelaufen. Lade die Seite neu.';
        } elseif ($aktion === 'abmelden') {
            // Die Konto-ID wird gelöscht und die Sitzungs-ID gewechselt.
            $_SESSION = [];
            session_regenerate_id(true);
            weiterZurStartseite();
        } elseif ($aktion === 'mitarbeiter_anlegen' || $aktion === 'mitarbeiter_bearbeiten') {
            $istBearbeitung = $aktion === 'mitarbeiter_bearbeiten';
            $id = filter_input(INPUT_POST, 'mitarbeiter_id', FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);
            if (!$verwaltung) {
                http_response_code(403);
                $meldung = 'Melde dich als demo an, um Mitarbeitende zu verwalten.';
            } elseif ($istBearbeitung && !$id) {
                http_response_code(400);
                $meldung = 'Wähle zuerst den Eintrag aus, den du bearbeiten willst.';
            } else {
                $formular = mitarbeiterFormularwerte($_POST);
                $bearbeitenId = $istBearbeitung ? $id : null;
                try {
                    speichereMitarbeiter($db, $formular, $bearbeitenId);
                    $_SESSION['hinweis'] = $istBearbeitung
                        ? 'Die Änderungen wurden gespeichert.'
                        : 'Der Mitarbeitereintrag wurde angelegt.';
                    weiterZurStartseite();
                } catch (DomainException $fehler) {
                    http_response_code(422);
                    $meldung = $fehler->getMessage();
                } catch (PDOException $fehler) {
                    $meldung = match ((int) ($fehler->errorInfo[1] ?? 0)) {
                        1062 => 'Diese Mitarbeiternummer ist bereits vergeben.',
                        1452 => 'Die ausgewählte Person für die Vorgesetztenzuordnung fehlt.',
                        default => throw $fehler,
                    };
                    http_response_code(409);
                }
            }
        } elseif ($aktion === 'mitarbeiter_loeschen' || $aktion === 'mitarbeiter_wiederherstellen') {
            $id = filter_input(INPUT_POST, 'mitarbeiter_id', FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);
            if (!$verwaltung) {
                http_response_code(403);
                $meldung = 'Melde dich als demo an, um Mitarbeitende zu verwalten.';
            } elseif (!$id || $id === (int) $profil['id']) {
                http_response_code(400);
                $meldung = 'Wähle einen anderen Mitarbeitereintrag.';
            } else {
                // Soft Delete verändert nur das Flag. Die Zeile und ihre Verweise bleiben erhalten.
                $ziel = $aktion === 'mitarbeiter_loeschen' ? 1 : 0;
                $status = $db->prepare(<<<'SQL'
                    UPDATE mitarbeiter SET ist_geloescht = ?
                    WHERE id = ? AND id <> ? AND ist_geloescht <> ?
                    SQL
                );
                $status->execute([$ziel, $id, $profil['id'], $ziel]);
                if ($status->rowCount() === 1) {
                    $_SESSION['hinweis'] = $ziel === 1
                        ? 'Der Eintrag wurde als gelöscht markiert.'
                        : 'Der Eintrag ist wieder aktiv.';
                } else {
                    $_SESSION['hinweis'] = 'Für diesen Eintrag war keine Änderung mehr nötig.';
                }
                weiterZurStartseite();
            }
        } elseif ($aktion === 'anmelden') {
            $name = $_POST['benutzername'] ?? '';
            $passwort = $_POST['passwort'] ?? '';
            $benutzername = is_string($name) ? trim($name) : '';

            if (preg_match('/\A[A-Za-z0-9_.-]{1,60}\z/', $benutzername)
                && is_string($passwort) && strlen($passwort) <= 72
                && !str_contains($passwort, "\0")) {
                // Der Platzhalter trennt die SQL-Anweisung von der Benutzereingabe.
                $suche = $db->prepare(<<<'SQL'
                    SELECT k.id, k.passwort_hash
                    FROM mitarbeiter_konto AS k
                    JOIN mitarbeiter AS m ON m.id = k.mitarbeiter_id
                    WHERE k.benutzername = ? AND m.ist_geloescht = FALSE
                    SQL
                );
                $suche->execute([$benutzername]);
                $konto = $suche->fetch();

                // password_verify() vergleicht die Eingabe mit dem gespeicherten Hash.
                if ($konto && password_verify($passwort, $konto['passwort_hash'])) {
                    session_regenerate_id(true);
                    $_SESSION = ['konto_id' => (int) $konto['id']];
                    weiterZurStartseite();
                }
            }

            http_response_code(401);
            $meldung = 'Benutzername oder Passwort stimmt nicht.';
        } else {
            http_response_code(400);
            $meldung = 'Lade die Seite neu und versuche es noch einmal.';
        }
    }

    if ($verwaltung) {
        // Dieselbe Tabelle liefert die aktive Liste und den Nachweis zum Soft Delete.
        $mitarbeiter = $db->query(<<<'SQL'
            SELECT id, mitarbeiter_nummer, vorname, nachname, abteilung
            FROM mitarbeiter
            WHERE ist_geloescht = FALSE
            ORDER BY mitarbeiter_nummer
            SQL
        )->fetchAll();
        $archiv = $db->query(<<<'SQL'
            SELECT id, mitarbeiter_nummer, vorname, nachname
            FROM mitarbeiter
            WHERE ist_geloescht <> FALSE
            ORDER BY mitarbeiter_nummer
            SQL
        )->fetchAll();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            $id = filter_input(INPUT_GET, 'bearbeiten', FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);
            if ($id) {
                $suche = $db->prepare(<<<'SQL'
                    SELECT mitarbeiter_nummer, vorname, nachname, abteilung, eintritts_datum,
                           austritts_datum, gehalt, stundenlohn, wochenstunden, vorgesetzter_id
                    FROM mitarbeiter
                    WHERE id = ? AND ist_geloescht = FALSE
                    SQL
                );
                $suche->execute([$id]);
                $eintrag = $suche->fetch();
                if ($eintrag) {
                    $bearbeitenId = $id;
                    $formular = mitarbeiterFormularwerte($eintrag);
                } else {
                    http_response_code(404);
                    $meldung = 'Dieser Eintrag ist nicht mehr aktiv.';
                }
            } elseif (($_GET['neu'] ?? '') === '1') {
                $formular = mitarbeiterFormularwerte([]);
            }
        }
    }
} catch (InvalidArgumentException $fehler) {
    http_response_code(503);
    $meldung = $fehler->getMessage();
} catch (PDOException $fehler) {
    error_log('Mitarbeiter-Login: Datenbankfehler ' . $fehler->getCode());
    http_response_code(503);
    $bereit = false;
    $profil = null;
    $verwaltung = false;
    $meldung = 'Die Datenbank ist gerade nicht erreichbar. Prüfe den Stack in Portainer.';
}
?>
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mitarbeiter-Login</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<main class="rahmen">
    <header class="kopf">
        <h1>Mitarbeiterbereich</h1>
    </header>

    <?php if ($meldung !== ''): ?>
        <p class="meldung" role="alert"><?= html($meldung) ?></p>
    <?php endif; ?>
    <?php if ($hinweis !== ''): ?>
        <p class="hinweis" role="status"><?= html($hinweis) ?></p>
    <?php endif; ?>

    <?php // Nach der Anmeldung erscheint das Profil, sonst das Anmeldeformular. ?>
    <?php if ($profil): ?>
        <section class="karte" aria-labelledby="profil">
            <h2 id="profil"><?= html($profil['vorname'] . ' ' . $profil['nachname']) ?></h2>
            <dl class="profil">
                <div>
                    <dt>Mitarbeiternummer</dt>
                    <dd><?= html($profil['mitarbeiter_nummer']) ?></dd>
                </div>
                <div>
                    <dt>Abteilung</dt>
                    <dd><?= html($profil['abteilung']) ?></dd>
                </div>
                <div>
                    <dt>Eintrittsdatum</dt>
                    <dd><?= html((new DateTimeImmutable($profil['eintritts_datum']))->format('d.m.Y')) ?></dd>
                </div>
                <div>
                    <dt>Vorgesetzter</dt>
                    <dd><?= html($profil['vorgesetzter'] ?? 'Keine Zuordnung') ?></dd>
                </div>
            </dl>
            <form method="post">
                <input type="hidden" name="aktion" value="abmelden">
                <input type="hidden" name="csrf" value="<?= html($_SESSION['csrf']) ?>">
                <button type="submit" class="abmelden">Abmelden</button>
            </form>
        </section>
        <?php if ($verwaltung): ?>
            <?php if ($formular !== null): ?>
                <?php require dirname(__DIR__) . '/config/mitarbeiter-formular.php'; ?>
            <?php endif; ?>
            <section class="karte" aria-labelledby="aktive-mitarbeiter">
                <h2 id="aktive-mitarbeiter">Aktive Mitarbeitende</h2>
                <p>Beim Löschen setzt MariaDB das Feld <code>ist_geloescht</code> auf <code>TRUE</code>.</p>
                <p><a class="formularlink" href="?neu=1#mitarbeiter-formular">Mitarbeiter anlegen</a></p>
                <div class="tabelle">
                    <table>
                        <thead>
                            <tr><th>Nr.</th><th>Name</th><th>Abteilung</th><th>Aktion</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($mitarbeiter as $eintrag): ?>
                            <tr>
                                <td><?= html($eintrag['mitarbeiter_nummer']) ?></td>
                                <td><?= html($eintrag['vorname'] . ' ' . $eintrag['nachname']) ?></td>
                                <td><?= html($eintrag['abteilung']) ?></td>
                                <td class="aktionen">
                                    <a href="?bearbeiten=<?= (int) $eintrag['id'] ?>#mitarbeiter-formular">Bearbeiten</a>
                                    <?php if ((int) $eintrag['id'] === (int) $profil['id']): ?>
                                        Eigenes Profil
                                    <?php else: ?>
                                        <form method="post">
                                            <input type="hidden" name="aktion" value="mitarbeiter_loeschen">
                                            <input type="hidden" name="csrf" value="<?= html($_SESSION['csrf']) ?>">
                                            <input type="hidden" name="mitarbeiter_id" value="<?= (int) $eintrag['id'] ?>">
                                            <button type="submit" class="loeschen">Löschen</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
            <section class="karte" aria-labelledby="archiv">
                <h2 id="archiv">Als gelöscht markiert</h2>
                <?php if ($archiv === []): ?>
                    <p>Aktuell ist kein Eintrag als gelöscht markiert.</p>
                <?php else: ?>
                    <ul class="archivliste">
                    <?php foreach ($archiv as $eintrag): ?>
                        <li>
                            <?= html($eintrag['mitarbeiter_nummer'] . ' · ' . $eintrag['vorname'] . ' ' . $eintrag['nachname']) ?>
                            <form method="post">
                                <input type="hidden" name="aktion" value="mitarbeiter_wiederherstellen">
                                <input type="hidden" name="csrf" value="<?= html($_SESSION['csrf']) ?>">
                                <input type="hidden" name="mitarbeiter_id" value="<?= (int) $eintrag['id'] ?>">
                                <button type="submit">Wiederherstellen</button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    <?php else: ?>
        <section class="karte" aria-labelledby="anmeldung">
            <h2 id="anmeldung">Anmelden</h2>
            <form method="post" class="login">
                <input type="hidden" name="aktion" value="anmelden">
                <input type="hidden" name="csrf" value="<?= html($_SESSION['csrf']) ?>">
                <label>Benutzername
                    <input name="benutzername" required maxlength="60" autocomplete="username"
                           autocapitalize="none" value="<?= html($benutzername) ?>">
                </label>
                <label>Passwort
                    <input name="passwort" type="password" required maxlength="72"
                           autocomplete="current-password">
                </label>
                <button type="submit"<?= $bereit ? '' : ' disabled' ?>>Anmelden</button>
            </form>
        </section>
    <?php endif; ?>
</main>
</body>
</html>
