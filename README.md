# Mitarbeiter-Login

Eine kleine Mitarbeiterverwaltung für die DB2-Übungs-VM. Melde dich als `demo` an. Danach siehst du dein Profil, die aktiven Mitarbeitenden und die als gelöscht markierten Einträge.

## In Portainer starten

1. Lege im Windows-Explorer den Ordner `\\docker.local\docker\Mitarbeiter-Login` an. Kopiere `html` und `config` hinein.
2. Wähle in Portainer **Stacks → Add stack → Web editor**, nenne den Stack `mitarbeiter-login` und füge [stack.yaml](stack.yaml) ein.
3. Scrolle unter dem Editor zu **Environment variables**. Klicke pro Variable auf **Add environment variable**, gib unter **Name** den angegebenen Namen und unter **Value** dein gewähltes Passwort ein. Klicke dann auf **Deploy the stack**. [Portainer-Dokumentation](https://docs.portainer.io/user/docker/stacks/add)

   | Name | Value |
   |---|---|
   | `MITARBEITER_DB_PASSWORT` | Passwort, mit dem sich PHP bei MariaDB anmeldet |
   | `MITARBEITER_START_PASSWORT` | Eigenes Passwort für `demo` mit 12 bis 72 Zeichen aus Buchstaben und Zahlen |

4. Öffne `http://docker.local:8095/` und melde dich als `demo` mit dem Startpasswort an.

[.env.example](.env.example) zeigt dieselben Variablen im Dateiformat `NAME=WERT`. Für diese Übung genügt die Eingabe direkt in Portainer.

Das Startpasswort dient der erstmaligen Einrichtung des Kontos. Bei einem vorhandenen Stack kopierst du die aktualisierten Ordner `html` und `config` über SMB an dieselbe Stelle und lädst die Seite neu. PHP ergänzt die neuen Spalten und die fünf Beispielpersonen. Eine bereits vorhandene Löschspalte wird unter dem Namen `ist_geloescht` weitergeführt. Bestehende Personen, Konten und Passwörter bleiben im Volume `mitarbeiter_daten` erhalten.

## Tabellen und Anmeldung verstehen

| Tabelle | Inhalt |
|---|---|
| `mitarbeiter` | Stammdaten, Eintritt und Austritt, Vergütung und `ist_geloescht`. `vorgesetzter_id` verweist auf einen weiteren Mitarbeiter derselben Tabelle. |
| `mitarbeiter_konto` | Benutzername und Passwort-Hash. Ein eindeutiger Fremdschlüssel erlaubt höchstens ein Konto pro Mitarbeiter. |

Beim ersten Aufruf legt [bootstrap.php](config/bootstrap.php) fünf fiktive Mitarbeitende und das Konto `demo` an. Bei einer frischen Einrichtung gehört das Konto zu Alex Meyer. Sarah König ist wie im Ausgangsbestand bereits als gelöscht markiert. In [index.php](html/index.php) liest PHP beim Login den Hash mit einer vorbereiteten Abfrage. `password_verify()` prüft das eingegebene Passwort. Nach erfolgreicher Anmeldung speichert die Sitzung die Konto-ID. [PHP-Dokumentation](https://www.php.net/manual/de/function.password-verify.php)

## Löschen als UPDATE nachvollziehen

1. Melde dich als `demo` an und klicke bei einem anderen aktiven Eintrag, etwa Thomas Bauer, auf **Löschen**.
2. Vergleiche die Abschnitte **Aktive Mitarbeitende** und **Als gelöscht markiert**. Das eigene Profil bleibt für die Verwaltung verfügbar.
3. Prüfe in der Datenbank, ob die Zeile dieselbe ID hat und `ist_geloescht` jetzt `1` ist. Das Formular setzt beim Speichern `ist_geloescht = TRUE`. Die aktive Liste verwendet `WHERE ist_geloescht = FALSE`.

Öffne in Portainer die **Console** des Containers `db`. Mit dem folgenden Befehl gelangst du in die SQL-Sitzung. Gib dort das Datenbankpasswort ein.

```bash
mariadb -u login_app -p mitarbeiter_login
```

Führe die Abfragen aus [01-tabellen-ansehen.sql](sql/01-tabellen-ansehen.sql) aus. Du siehst Stammdaten und Löschstatus sowie die Verbindung zwischen Konto, Person und Vorgesetzten. Beim Hash wird nur seine Länge angezeigt.

## Quellen und Hilfsmittel

- Fünf fiktive Mitarbeitende aus einem Unterrichtsbeispiel zu Soft Delete.
- KI-Unterstützung bei der Erstellung und Prüfung dieses Laborbeispiels.
