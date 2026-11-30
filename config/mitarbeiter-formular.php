<?php
// Beide Aktionen verwenden dasselbe Formular. Die ID bestimmt beim Bearbeiten die Zeile.
$aktionenName = $bearbeitenId === null ? 'mitarbeiter_anlegen' : 'mitarbeiter_bearbeiten';
$vorgesetzterId = (int) $formular['vorgesetzter_id'];
$auswahlIds = array_map('intval', array_column($mitarbeiter, 'id'));
?>
<section class="karte" id="mitarbeiter-formular" aria-labelledby="formular-titel">
    <h2 id="formular-titel"><?= $bearbeitenId === null ? 'Mitarbeiter anlegen' : 'Mitarbeiter bearbeiten' ?></h2>
    <p>Fülle die Stammdaten und das Eintrittsdatum aus. Weitere Angaben sind freiwillig.</p>
    <form method="post" action="./#mitarbeiter-formular" class="mitarbeiter-formular">
        <input type="hidden" name="aktion" value="<?= $aktionenName ?>">
        <input type="hidden" name="csrf" value="<?= html($_SESSION['csrf']) ?>">
        <?php if ($bearbeitenId !== null): ?>
            <input type="hidden" name="mitarbeiter_id" value="<?= $bearbeitenId ?>">
        <?php endif; ?>
        <div class="formularfelder">
            <label>Mitarbeiternummer
                <input name="mitarbeiter_nummer" required maxlength="20" value="<?= html($formular['mitarbeiter_nummer']) ?>">
            </label>
            <label>Abteilung
                <input name="abteilung" required maxlength="50" value="<?= html($formular['abteilung']) ?>">
            </label>
            <label>Vorname
                <input name="vorname" required maxlength="50" value="<?= html($formular['vorname']) ?>">
            </label>
            <label>Nachname
                <input name="nachname" required maxlength="50" value="<?= html($formular['nachname']) ?>">
            </label>
            <label>Eintrittsdatum
                <input name="eintritts_datum" type="date" required value="<?= html($formular['eintritts_datum']) ?>">
            </label>
            <label>Austrittsdatum
                <input name="austritts_datum" type="date" value="<?= html($formular['austritts_datum']) ?>">
            </label>
            <label>Festgehalt in Euro
                <input name="gehalt" inputmode="decimal" maxlength="11" value="<?= html($formular['gehalt']) ?>">
            </label>
            <label>Stundenlohn in Euro
                <input name="stundenlohn" inputmode="decimal" maxlength="8" value="<?= html($formular['stundenlohn']) ?>">
            </label>
            <label>Wochenstunden
                <input name="wochenstunden" type="number" min="0" max="168" step="1" value="<?= html($formular['wochenstunden']) ?>">
            </label>
            <label>Vorgesetzte Person
                <select name="vorgesetzter_id">
                    <option value="">Keine Zuordnung</option>
                    <?php if ($vorgesetzterId > 0 && !in_array($vorgesetzterId, $auswahlIds, true)): ?>
                        <option value="<?= $vorgesetzterId ?>" selected>Bisherige Auswahl (nicht in der aktiven Liste)</option>
                    <?php endif; ?>
                    <?php foreach ($mitarbeiter as $option): ?>
                        <?php $optionId = (int) $option['id']; ?>
                        <?php if ($optionId !== $bearbeitenId): ?>
                            <option value="<?= $optionId ?>"<?= $optionId === $vorgesetzterId ? ' selected' : '' ?>>
                                <?= html($option['mitarbeiter_nummer'] . ' · ' . $option['vorname'] . ' ' . $option['nachname']) ?>
                            </option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <div class="formularaktionen">
            <button type="submit">Speichern</button>
            <a href="./">Abbrechen</a>
        </div>
    </form>
</section>
