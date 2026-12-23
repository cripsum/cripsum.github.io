<?php
/**
 * Il player della musica nella card del profilo.
 *
 * Un solo markup per i quattro stili (Classico, Compatto, Centrato, Vinile):
 * quale si vede lo decide `data-music-theme` sul body, le forme stanno in
 * assets/css/profile-player.css, il comportamento in
 * assets/js/profile-player.js.
 */

/**
 * @param array{title?:string,artist?:string,cover?:string,src?:string,volume?:float,with_audio?:bool,hidden?:bool} $o
 */
function profile_render_audio_player(array $o = []): void
{
    $en = cripsum_preferred_lang() === 'en';
    $say = static fn(string $it, string $enText): string => profile_h($en ? $enText : $it);
    $title = trim((string)($o['title'] ?? '')) ?: ($en ? 'Untitled' : 'Senza titolo');
    $artist = trim((string)($o['artist'] ?? ''));
    $cover = trim((string)($o['cover'] ?? ''));
    $volume = (float)($o['volume'] ?? 0.18);
    ?>
    <div class="profile-audio-player mp<?php echo $cover !== '' ? ' has-cover' : ''; ?> is-idle" data-audio-player data-part="player" role="group" aria-label="<?php echo $say('Musica del profilo', 'Profile music'); ?>"<?php echo !empty($o['hidden']) ? ' style="display: none;"' : ''; ?>>
        <?php if (!empty($o['with_audio'])): ?>
            <audio id="profileAudio" preload="metadata" loop data-default-volume="<?php echo $volume; ?>" src="<?php echo profile_h((string)($o['src'] ?? '')); ?>"></audio>
        <?php endif; ?>
        <div class="mp-box">
            <span class="mp-back" aria-hidden="true"></span>
            <span class="mp-art" data-audio-art aria-hidden="true">
                <span class="mp-disc"></span>
                <span class="mp-cover"><span class="mp-eq"><?php echo str_repeat('<i></i>', 21); ?></span><?php if ($cover !== ''): ?><img src="<?php echo profile_h($cover); ?>" alt="" decoding="async"><?php endif; ?></span>
                <span class="mp-sheen"></span>
                <span class="mp-arm"><span></span></span>
            </span>
            <span class="mp-text">
                <strong class="mp-title"><span class="mp-run"><?php echo profile_h($title); ?></span></strong>
                <span class="mp-artist"<?php echo $artist === '' ? ' hidden' : ''; ?>><span class="mp-run"><?php echo profile_h($artist); ?></span></span>
            </span>
            <button class="mp-play js-profile-audio-toggle" type="button" aria-label="<?php echo $say('Riproduci', 'Play'); ?>"><i id="profileAudioIcon" class="fa-solid fa-play" aria-hidden="true"></i></button>
            <button class="mp-btn mp-loop is-on" type="button" aria-pressed="true" aria-label="<?php echo $say('Ripeti il brano', 'Repeat the song'); ?>"><i class="fa-solid fa-repeat" aria-hidden="true"></i></button>
            <button class="mp-btn mp-back10" type="button" aria-label="<?php echo $say('Indietro di 10 secondi', 'Back 10 seconds'); ?>"><i class="fa-solid fa-arrow-rotate-left" aria-hidden="true"></i><span aria-hidden="true">10</span></button>
            <button class="mp-btn mp-next10" type="button" aria-label="<?php echo $say('Avanti di 10 secondi', 'Forward 10 seconds'); ?>"><i class="fa-solid fa-arrow-rotate-right" aria-hidden="true"></i><span aria-hidden="true">10</span></button>
            <span class="mp-seek">
                <span class="mp-time" id="profileAudioCurrent">0:00</span>
                <input class="mp-range" id="profileAudioProgress" type="range" min="0" max="100" step="0.1" value="0" aria-label="<?php echo $say('Avanzamento del brano', 'Song progress'); ?>">
                <span class="mp-time mp-time--total" id="profileAudioTotal">0:00</span>
            </span>
            <span class="mp-volume">
                <button class="mp-btn js-profile-volume-toggle" type="button" aria-label="<?php echo $say('Volume', 'Volume'); ?>"><i id="profileVolumeIcon" class="fa-solid fa-volume-low" aria-hidden="true"></i></button>
                <span class="mp-volume__pop"><input class="mp-range" id="profileVolumeSlider" type="range" min="0" max="1" step="0.01" value="<?php echo $volume; ?>" style="--mp-v: <?php echo $volume; ?>" aria-label="<?php echo $say('Livello del volume', 'Volume level'); ?>"></span>
            </span>
        </div>
    </div>
    <?php
}
