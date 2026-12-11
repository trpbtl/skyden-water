<?php
/**
 * Product photos that ship with the store, by brand (files in sql/images, see SOURCES.md).
 * Raise PHOTOS_VERSION when a file changes so bin/sync_photos.php copies it into a live database.
 */
const PHOTOS_VERSION = 3;

return ['verna.webp' => 'Verna', 'awake.webp' => 'Awake', 'voltic.webp' => 'Voltic', 'belaqua.webp' => 'Bel Aqua', 'sky.webp' => 'Sky',
        'perla.webp' => 'Perla', 'slemfit.webp' => 'Slemfit'];
