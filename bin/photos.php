<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: finding and preparing the product photos (web image search, tricycle and water-pack images) with Claude.
 * Mine: which photos to use for each brand.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Product photos that ship with the store, by brand (files in sql/images, see SOURCES.md).
 * Raise PHOTOS_VERSION when a file changes so bin/sync_photos.php copies it into a live database.
 */
const PHOTOS_VERSION = 3;

return ['verna.webp' => 'Verna', 'awake.webp' => 'Awake', 'voltic.webp' => 'Voltic', 'belaqua.webp' => 'Bel Aqua', 'sky.webp' => 'Sky',
        'perla.webp' => 'Perla', 'slemfit.webp' => 'Slemfit'];
