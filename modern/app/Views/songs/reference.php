<h3><?= esc($detail['title']) ?></h3>
<p>Paroles non reproduites : autorisation de republication non établie.
    Cette référence est recherchable par son titre et ses métadonnées disponibles, pas par ses paroles.</p>
<p><a href="<?= esc($detail['source_url'], 'attr') ?>">Consulter le catalogue source</a></p>
<?php if ($detail['lyrics_author_id'] === null && $detail['lyrics_author2_id'] === null && $detail['melody_author_id'] === null): ?>
    <p>Auteurs et compositeurs non renseignés par la source.</p>
<?php endif ?>
