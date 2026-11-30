-- Mitarbeiter-Login: Stamm- und Kontodaten ansehen.
-- Öffne zuerst die Webseite. PHP erstellt die Tabellen und legt das Demokonto an.
-- Führe die Abfragen einzeln aus. Sie zeigen den Aufbau und lesen Daten.
USE mitarbeiter_login;

-- 1. SHOW CREATE TABLE zeigt die SQL-Anweisung für den Tabellenaufbau.
-- PRIMARY KEY legt fest, welche Spalte eine Zeile eindeutig identifiziert.
-- UNIQUE verlangt unterschiedliche Werte. FOREIGN KEY prüft Verweise auf andere Zeilen.
SHOW CREATE TABLE mitarbeiter;
SHOW CREATE TABLE mitarbeiter_konto;

-- 2. Lies die Mitarbeitenden einzeln. Vergleiche id und vorgesetzter_id.
-- Bei Alex steht in vorgesetzter_id die ID von Max. NULL bedeutet keine Zuordnung.
SELECT id, mitarbeiter_nummer, vorname, nachname, vorgesetzter_id,
       gehalt, stundenlohn, wochenstunden, ist_geloescht
FROM mitarbeiter
ORDER BY mitarbeiter_nummer;

-- Kontrolliere nach dem Klick auf „Löschen“: Die Zeile ist weiterhin gespeichert.
SELECT id, mitarbeiter_nummer, vorname, nachname, ist_geloescht
FROM mitarbeiter
WHERE ist_geloescht = TRUE
ORDER BY mitarbeiter_nummer;

-- 3. Die mitarbeiter_id des Kontos demo verweist auf die id des Mitarbeiters Alex.
SELECT benutzername, mitarbeiter_id
FROM mitarbeiter_konto;

-- 4. JOIN verbindet Konto und Mitarbeiter über die passende ID.
-- AS vergibt Kurznamen: k steht für Konto und m für Mitarbeiter.
-- v ist dieselbe Mitarbeitertabelle in der Rolle des Vorgesetzten (Self Join).
-- LEFT JOIN behält den Mitarbeiter im Ergebnis, wenn kein Vorgesetzter eingetragen ist.
-- CONCAT verbindet Vorname, Leerzeichen und Nachname. Bei NULL liefert es hier NULL.
-- CHAR_LENGTH zählt die Zeichen des gespeicherten Passwort-Hashes.
-- Bei frischer Einrichtung: demo gehört zu Alex Meyer. Vorgesetzter ist Max.
SELECT k.benutzername,
       m.mitarbeiter_nummer,
       CONCAT(m.vorname, ' ', m.nachname) AS mitarbeiter,
       m.abteilung,
       CONCAT(v.vorname, ' ', v.nachname) AS vorgesetzter,
       CHAR_LENGTH(k.passwort_hash) AS hash_laenge
FROM mitarbeiter_konto AS k
JOIN mitarbeiter AS m ON m.id = k.mitarbeiter_id
LEFT JOIN mitarbeiter AS v ON v.id = m.vorgesetzter_id;
