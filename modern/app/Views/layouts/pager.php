<nav class="page-pager" aria-label="<?= esc($pagerLabel, 'attr') ?>">
    <?php if ($previousUrl !== null): ?>
        <a class="nav-button" rel="prev" href="<?= esc($previousUrl, 'attr') ?>"><span aria-hidden="true">←</span> Précédent</a>
    <?php else: ?>
        <span class="nav-button is-disabled" aria-disabled="true"><span aria-hidden="true">←</span> Précédent</span>
    <?php endif ?>
    <span class="page-position"><?= esc($position) ?></span>
    <?php if ($nextUrl !== null): ?>
        <a class="nav-button" rel="next" href="<?= esc($nextUrl, 'attr') ?>">Suivant <span aria-hidden="true">→</span></a>
    <?php else: ?>
        <span class="nav-button is-disabled" aria-disabled="true">Suivant <span aria-hidden="true">→</span></span>
    <?php endif ?>
</nav>
