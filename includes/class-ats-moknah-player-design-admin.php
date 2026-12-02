<?php

namespace AtsMoknahPlugin;

if (!defined('ABSPATH')) exit;

class PlayerDesignAdmin
{
    private const PREVIEW_TEST_AUDIO_URL = 'https://api-storage.moknah.io/testing/120/85fa0c66-6b09-4498-ac9d-6c79834c4d12.mp3';
    private const PREVIEW_TEST_SRT_URL = 'https://api-storage.moknah.io/testing/120/1e2336f0-c8bc-4304-a716-0f9b408f8b40.srt';
    private const PLAYER_MESSAGE_STRING_KEY = 'ats_player_audio_message';
    public const BASE_CSS_MAX = 200000;

    /** Hash of the plugin's shipped player stylesheet, to detect plugin updates after a user edited it. */
    public static function defaultPlayerCssVersion(): string
    {
        $file = ATS_MOKNAH_PATH . 'assets/css/mk-mp-d1.css';
        return file_exists($file) ? md5((string)file_get_contents($file)) : '';
    }

    private static function registerPlayerMessageString(string $message): void
    {
        if (function_exists('pll_register_string')) {
            pll_register_string(self::PLAYER_MESSAGE_STRING_KEY, $message, 'ATS Moknah');
        }

        do_action('wpml_register_single_string', 'ATS Moknah', self::PLAYER_MESSAGE_STRING_KEY, $message);
    }

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'registerMenu']);
        add_action('wp_ajax_atsmoknah_publish_player_preset', [self::class, 'ajaxPublishPlayerPreset']);
        add_action('template_redirect', [self::class, 'renderThemePreviewFrame']);
    }

    public static function registerMenu(): void
    {
        add_submenu_page(
            'ats-moknah-article-to-speech',
            __('Player Design', 'ats-moknah-article-to-speech'),
            __('Player Design', 'ats-moknah-article-to-speech'),
            'manage_options',
            'ats-moknah-player-design',
            [self::class, 'renderPlayerPreviewPage']
        );
    }

    public static function renderPlayerPreviewPage(): void
    {
        Admin::renderPlayerPreviewPageLegacy();
    }

    /**
     * Built-in "Pro" player presets: colours + a Custom CSS layer that restyles and re-lays-out the player.
     * The CSS loads into Player Design → Custom CSS → Additional CSS, so it can be edited after loading.
     * Keys must start with __mk_ so they are treated as built-in.
     */
    public static function modernPresets(): array
    {
        return [
            '__mk_pro_aurora' => [
                'label' => __('Pro: Aurora Card', 'ats-moknah-article-to-speech'),
                'preset' => [
                    'darkBg' => '#0d0f1f',
                    'darkAccent' => '#8b7bff',
                    'darkText' => '#ffffff',
                    'lightBg' => '#ffffff',
                    'lightAccent' => '#6b5bff',
                    'lightText' => '#14142b',
                    'hlStyle' => 'pill',
                    'hlAnimation' => 'pop',
                    'hlColor' => '#6b5bff',
                    'hlTextColor' => '#ffffff',
                    'hlBold' => '0',
                    'hlThickness' => '3',
                    'hlSpeed' => 'normal',
                    'defaultPin' => 'pinned',
                    'defaultTheme' => 'dark',
                    'visualizerEnabled' => '1',
                    'customCss' => <<<'CSS'
#mk-mp-d1 .mk-mp-d1-icon-btn{border:0;background:transparent;min-width:34px;height:34px;padding:0 8px;border-radius:10px;color:color-mix(in srgb,var(--mk-mp-d1-text-primary) 78%,transparent)}
#mk-mp-d1 .mk-mp-d1-icon-btn:hover{background:color-mix(in srgb,var(--mk-mp-d1-text-primary) 9%,transparent);color:var(--mk-mp-d1-text-primary);transform:none}
#mk-mp-d1 .mk-mp-d1-icon-btn.is-active,#mk-mp-d1.mk-mp-pinned .mk-mp-d1-pin-toggle{background:color-mix(in srgb,var(--mk-mp-d1-accent) 18%,transparent);color:var(--mk-mp-d1-accent);border:0}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-pin-toggle::after{display:none}
#mk-mp-d1 #mk-mp-d1-speed-btn{font-weight:700;font-size:12px}
#mk-mp-d1 .mk-mp-d1-progress-bar::-webkit-slider-thumb{width:12px;height:12px;border:0;background:var(--mk-mp-d1-text-primary);box-shadow:0 0 0 3px color-mix(in srgb,var(--mk-mp-d1-accent) 45%,transparent);transform:scale(0);transition:transform .15s}
#mk-mp-d1 .mk-mp-d1-progress-container:hover .mk-mp-d1-progress-bar::-webkit-slider-thumb{transform:scale(1)}
#mk-mp-d1 .mk-mp-d1-progress-bar::-moz-range-thumb{width:12px;height:12px;border:0;background:var(--mk-mp-d1-text-primary)}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-progress-section,#mk-mp-d1.mk-mp-pinned .mk-mp-d1-track-info{display:contents}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-controls-wrapper{display:grid;align-items:center}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-play-pause{grid-area:play}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-title{grid-area:title;min-width:0}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-progress-container{grid-area:prog}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-signature{grid-area:sig}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-right-controls{grid-area:ctrl;min-width:0}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-volume-wrapper{flex:0 0 auto;max-width:none}

/* ✦ Aurora Card */
#mk-mp-d1 .mk-mp-d1-audio-player{overflow:hidden;border-radius:26px;border:1px solid color-mix(in srgb,var(--mk-mp-d1-text-primary) 10%,transparent);box-shadow:0 30px 60px -28px rgba(20,16,70,.55)}
#mk-mp-d1 .mk-mp-d1-audio-player::before{content:"";position:absolute;inset:-60% -30%;z-index:0;pointer-events:none;opacity:.7;filter:blur(38px);
  background:radial-gradient(28% 30% at 25% 35%,color-mix(in srgb,var(--mk-mp-d1-accent) 75%,transparent),transparent 70%),
             radial-gradient(24% 26% at 75% 30%,rgba(255,106,213,.55),transparent 70%),
             radial-gradient(30% 30% at 55% 75%,rgba(94,231,255,.45),transparent 70%);
  animation:ats-aurora 16s ease-in-out infinite alternate}
#mk-mp-d1.mk-mp-theme-light .mk-mp-d1-audio-player::before{opacity:.35}
@keyframes ats-aurora{to{transform:translate3d(8%,6%,0) rotate(12deg) scale(1.12)}}
#mk-mp-d1 .mk-mp-d1-play-pause{color:#fff;background:linear-gradient(145deg,var(--mk-mp-d1-accent),color-mix(in srgb,var(--mk-mp-d1-accent) 45%,#ff6ad5));box-shadow:0 10px 30px -8px color-mix(in srgb,var(--mk-mp-d1-accent) 80%,transparent),inset 0 1px 0 rgba(255,255,255,.35)}
#mk-mp-d1 .mk-mp-d1-play-pause:hover{background:linear-gradient(145deg,var(--mk-mp-d1-accent),color-mix(in srgb,var(--mk-mp-d1-accent) 45%,#ff6ad5))}
#mk-mp-d1 .mk-mp-d1-progress-bar{height:6px;border-radius:9px;background:color-mix(in srgb,var(--mk-mp-d1-text-primary) 16%,transparent)}
#mk-mp-d1 .mk-mp-d1-progress-bar::before{border-radius:9px;background:linear-gradient(90deg,var(--mk-mp-d1-accent),#ff6ad5)}
/* inline card layout */
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-audio-player{max-width:420px;margin-inline:auto;padding:30px 26px 18px}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-controls-wrapper{grid-template-columns:1fr 1fr;grid-template-areas:"play play" "title title" "prog prog" "time time" "ctrl ctrl" "sig sig";row-gap:12px}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-play-pause{justify-self:center;width:78px;height:78px;font-size:24px;margin-bottom:4px}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-play-pause:hover{transform:scale(1.06)}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-title{text-align:center;white-space:normal;font-size:19px;line-height:1.3;font-weight:800;letter-spacing:-.2px}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-time-info{grid-area:time;justify-content:space-between;margin-top:-6px;font-size:11px;font-weight:600;opacity:.75}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-separator{visibility:hidden}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-right-controls{justify-content:center;gap:6px;flex-wrap:wrap;padding:10px 6px 0;border-top:1px solid color-mix(in srgb,var(--mk-mp-d1-text-primary) 10%,transparent)}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-visualizer,#mk-mp-d1.mk-mp-pinned .mk-mp-d1-volume-slider{display:none !important}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-signature{text-align:center}
CSS,
                ],
            ],
            '__mk_pro_waveform' => [
                'label' => __('Pro: Waveform', 'ats-moknah-article-to-speech'),
                'preset' => [
                    'darkBg' => '#16161a',
                    'darkAccent' => '#ff5a1f',
                    'darkText' => '#f5f5f7',
                    'lightBg' => '#ffffff',
                    'lightAccent' => '#ff4f0f',
                    'lightText' => '#16161a',
                    'hlStyle' => 'underline',
                    'hlAnimation' => 'slide',
                    'hlColor' => '#ff4f0f',
                    'hlTextColor' => '',
                    'hlBold' => '1',
                    'hlThickness' => '4',
                    'hlSpeed' => 'normal',
                    'defaultPin' => 'pinned',
                    'defaultTheme' => 'dark',
                    'visualizerEnabled' => '1',
                    'customCss' => <<<'CSS'
#mk-mp-d1 .mk-mp-d1-icon-btn{border:0;background:transparent;min-width:34px;height:34px;padding:0 8px;border-radius:10px;color:color-mix(in srgb,var(--mk-mp-d1-text-primary) 78%,transparent)}
#mk-mp-d1 .mk-mp-d1-icon-btn:hover{background:color-mix(in srgb,var(--mk-mp-d1-text-primary) 9%,transparent);color:var(--mk-mp-d1-text-primary);transform:none}
#mk-mp-d1 .mk-mp-d1-icon-btn.is-active,#mk-mp-d1.mk-mp-pinned .mk-mp-d1-pin-toggle{background:color-mix(in srgb,var(--mk-mp-d1-accent) 18%,transparent);color:var(--mk-mp-d1-accent);border:0}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-pin-toggle::after{display:none}
#mk-mp-d1 #mk-mp-d1-speed-btn{font-weight:700;font-size:12px}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-progress-section,#mk-mp-d1.mk-mp-pinned .mk-mp-d1-track-info{display:contents}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-controls-wrapper{display:grid;align-items:center}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-play-pause{grid-area:play}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-title{grid-area:title;min-width:0}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-progress-container{grid-area:prog}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-signature{grid-area:sig}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-right-controls{grid-area:ctrl;min-width:0}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-volume-wrapper{flex:0 0 auto;max-width:none}

/* ✦ Waveform */
#mk-mp-d1{--ats-wave:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='240' height='40' viewBox='0 0 240 40'%3E%3Crect x='1' y='6.5' width='3' height='27' rx='1.5'/%3E%3Crect x='6' y='4.0' width='3' height='32' rx='1.5'/%3E%3Crect x='11' y='8.0' width='3' height='24' rx='1.5'/%3E%3Crect x='16' y='4.5' width='3' height='31' rx='1.5'/%3E%3Crect x='21' y='2.0' width='3' height='36' rx='1.5'/%3E%3Crect x='26' y='12.0' width='3' height='16' rx='1.5'/%3E%3Crect x='31' y='8.0' width='3' height='24' rx='1.5'/%3E%3Crect x='36' y='8.0' width='3' height='24' rx='1.5'/%3E%3Crect x='41' y='7.0' width='3' height='26' rx='1.5'/%3E%3Crect x='46' y='0.0' width='3' height='40' rx='1.5'/%3E%3Crect x='51' y='0.5' width='3' height='39' rx='1.5'/%3E%3Crect x='56' y='11.0' width='3' height='18' rx='1.5'/%3E%3Crect x='61' y='15.0' width='3' height='10' rx='1.5'/%3E%3Crect x='66' y='13.0' width='3' height='14' rx='1.5'/%3E%3Crect x='71' y='12.0' width='3' height='16' rx='1.5'/%3E%3Crect x='76' y='6.0' width='3' height='28' rx='1.5'/%3E%3Crect x='81' y='12.5' width='3' height='15' rx='1.5'/%3E%3Crect x='86' y='9.5' width='3' height='21' rx='1.5'/%3E%3Crect x='91' y='11.0' width='3' height='18' rx='1.5'/%3E%3Crect x='96' y='12.0' width='3' height='16' rx='1.5'/%3E%3Crect x='101' y='5.5' width='3' height='29' rx='1.5'/%3E%3Crect x='106' y='6.5' width='3' height='27' rx='1.5'/%3E%3Crect x='111' y='12.5' width='3' height='15' rx='1.5'/%3E%3Crect x='116' y='7.0' width='3' height='26' rx='1.5'/%3E%3Crect x='121' y='8.5' width='3' height='23' rx='1.5'/%3E%3Crect x='126' y='3.5' width='3' height='33' rx='1.5'/%3E%3Crect x='131' y='0.0' width='3' height='40' rx='1.5'/%3E%3Crect x='136' y='2.5' width='3' height='35' rx='1.5'/%3E%3Crect x='141' y='12.5' width='3' height='15' rx='1.5'/%3E%3Crect x='146' y='13.5' width='3' height='13' rx='1.5'/%3E%3Crect x='151' y='14.5' width='3' height='11' rx='1.5'/%3E%3Crect x='156' y='6.5' width='3' height='27' rx='1.5'/%3E%3Crect x='161' y='2.5' width='3' height='35' rx='1.5'/%3E%3Crect x='166' y='10.5' width='3' height='19' rx='1.5'/%3E%3Crect x='171' y='15.0' width='3' height='10' rx='1.5'/%3E%3Crect x='176' y='12.0' width='3' height='16' rx='1.5'/%3E%3Crect x='181' y='14.5' width='3' height='11' rx='1.5'/%3E%3Crect x='186' y='6.5' width='3' height='27' rx='1.5'/%3E%3Crect x='191' y='10.5' width='3' height='19' rx='1.5'/%3E%3Crect x='196' y='10.0' width='3' height='20' rx='1.5'/%3E%3Crect x='201' y='9.5' width='3' height='21' rx='1.5'/%3E%3Crect x='206' y='10.0' width='3' height='20' rx='1.5'/%3E%3Crect x='211' y='2.0' width='3' height='36' rx='1.5'/%3E%3Crect x='216' y='0.0' width='3' height='40' rx='1.5'/%3E%3Crect x='221' y='7.5' width='3' height='25' rx='1.5'/%3E%3Crect x='226' y='14.5' width='3' height='11' rx='1.5'/%3E%3Crect x='231' y='14.0' width='3' height='12' rx='1.5'/%3E%3Crect x='236' y='11.0' width='3' height='18' rx='1.5'/%3E%3C/svg%3E")}
#mk-mp-d1 .mk-mp-d1-audio-player{border-radius:18px;padding:16px 18px;box-shadow:0 16px 40px -22px rgba(0,0,0,.6);border:1px solid color-mix(in srgb,var(--mk-mp-d1-text-primary) 8%,transparent)}
#mk-mp-d1 .mk-mp-d1-progress-bar{height:40px;border-radius:0;background:color-mix(in srgb,var(--mk-mp-d1-text-primary) 22%,transparent);
  -webkit-mask:var(--ats-wave) repeat-x left center/auto 100%;mask:var(--ats-wave) repeat-x left center/auto 100%}
#mk-mp-d1 .mk-mp-d1-progress-bar::before{border-radius:0;background:linear-gradient(90deg,color-mix(in srgb,var(--mk-mp-d1-accent) 70%,#ffb347),var(--mk-mp-d1-accent))}
#mk-mp-d1 .mk-mp-d1-progress-bar::-webkit-slider-thumb{width:3px;height:40px;border:0;border-radius:2px;background:var(--mk-mp-d1-text-primary);box-shadow:none}
#mk-mp-d1 .mk-mp-d1-progress-bar::-webkit-slider-thumb:hover{transform:none}
#mk-mp-d1 .mk-mp-d1-progress-bar::-moz-range-thumb{width:3px;height:40px;border:0;border-radius:2px;background:var(--mk-mp-d1-text-primary)}
#mk-mp-d1 .mk-mp-d1-play-pause{width:56px;height:56px;color:#fff;box-shadow:0 8px 22px -8px var(--mk-mp-d1-accent)}
#mk-mp-d1 .mk-mp-d1-visualizer{display:none !important}
#mk-mp-d1 .mk-mp-d1-title{font-size:15px;font-weight:700}
/* inline layout */
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-controls-wrapper{grid-template-columns:auto 1fr auto;grid-template-areas:"play title time" "play prog prog" "ctrl ctrl sig";column-gap:16px;row-gap:6px}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-time-info{grid-area:time;font-size:12px;opacity:.7}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-right-controls{justify-content:flex-start;gap:2px;margin-top:4px}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-signature{align-self:end;justify-self:end;text-align:end}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-volume-slider{width:70px}
@container (max-width:520px){
 #mk-mp-d1.mk-mp-pinned .mk-mp-d1-controls-wrapper{grid-template-columns:auto 1fr;grid-template-areas:"play title" "play time" "prog prog" "ctrl ctrl" "sig sig"}
 #mk-mp-d1.mk-mp-pinned .mk-mp-d1-time-info{justify-self:start}
 #mk-mp-d1.mk-mp-pinned .mk-mp-d1-right-controls{justify-content:space-between;flex-wrap:nowrap}
 #mk-mp-d1.mk-mp-pinned .mk-mp-d1-volume-slider{display:none}
 #mk-mp-d1.mk-mp-pinned .mk-mp-d1-signature{justify-self:start}
}
CSS,
                ],
            ],
            '__mk_pro_editorial' => [
                'label' => __('Pro: Editorial', 'ats-moknah-article-to-speech'),
                'preset' => [
                    'darkBg' => '#141414',
                    'darkAccent' => '#ff4d5e',
                    'darkText' => '#f2f2f2',
                    'lightBg' => '#ffffff',
                    'lightAccent' => '#c8102e',
                    'lightText' => '#111111',
                    'hlStyle' => 'underline',
                    'hlAnimation' => 'fade',
                    'hlColor' => '#c8102e',
                    'hlTextColor' => '',
                    'hlBold' => '0',
                    'hlThickness' => '2',
                    'hlSpeed' => 'normal',
                    'defaultPin' => 'pinned',
                    'defaultTheme' => 'light',
                    'visualizerEnabled' => '1',
                    'customCss' => <<<'CSS'
#mk-mp-d1 .mk-mp-d1-icon-btn{border:0;background:transparent;min-width:34px;height:34px;padding:0 8px;border-radius:10px;color:color-mix(in srgb,var(--mk-mp-d1-text-primary) 78%,transparent)}
#mk-mp-d1 .mk-mp-d1-icon-btn:hover{background:color-mix(in srgb,var(--mk-mp-d1-text-primary) 9%,transparent);color:var(--mk-mp-d1-text-primary);transform:none}
#mk-mp-d1 .mk-mp-d1-icon-btn.is-active,#mk-mp-d1.mk-mp-pinned .mk-mp-d1-pin-toggle{background:color-mix(in srgb,var(--mk-mp-d1-accent) 18%,transparent);color:var(--mk-mp-d1-accent);border:0}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-pin-toggle::after{display:none}
#mk-mp-d1 #mk-mp-d1-speed-btn{font-weight:700;font-size:12px}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-progress-section,#mk-mp-d1.mk-mp-pinned .mk-mp-d1-track-info{display:contents}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-controls-wrapper{display:grid;align-items:center}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-play-pause{grid-area:play}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-title{grid-area:title;min-width:0}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-progress-container{grid-area:prog}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-signature{grid-area:sig}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-right-controls{grid-area:ctrl;min-width:0}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-volume-wrapper{flex:0 0 auto;max-width:none}

/* ✦ Editorial */
#mk-mp-d1{--ats-serif:Georgia,"Times New Roman","Noto Naskh Arabic","Amiri",serif}
#mk-mp-d1 .mk-mp-d1-audio-player{border-radius:0;box-shadow:none;padding:14px 4px 12px;border-top:3px solid var(--mk-mp-d1-text-primary);border-bottom:1px solid color-mix(in srgb,var(--mk-mp-d1-text-primary) 18%,transparent)}
#mk-mp-d1.mk-mp-unpinned .mk-mp-d1-audio-player{padding:12px 16px;border-radius:4px;box-shadow:0 10px 30px -12px rgba(0,0,0,.35)}
#mk-mp-d1 .mk-mp-d1-play-pause{width:46px;height:46px;font-size:15px;background:transparent;color:var(--mk-mp-d1-text-primary);border:2px solid var(--mk-mp-d1-text-primary);box-shadow:none}
#mk-mp-d1 .mk-mp-d1-play-pause:hover,#mk-mp-d1.mk-mp-is-playing .mk-mp-d1-play-pause{background:var(--mk-mp-d1-accent);border-color:var(--mk-mp-d1-accent);color:#fff;box-shadow:none;transform:none}
#mk-mp-d1 .mk-mp-d1-title{font-family:var(--ats-serif);font-size:18px;font-weight:700;letter-spacing:-.2px}
#mk-mp-d1 .mk-mp-d1-time-info{font-size:11px;font-weight:700;letter-spacing:.8px;text-transform:uppercase;color:var(--mk-mp-d1-accent)}
#mk-mp-d1 .mk-mp-d1-separator{color:inherit}
#mk-mp-d1 .mk-mp-d1-progress-bar,#mk-mp-d1 .mk-mp-d1-volume-slider{height:2px;border-radius:0;background:color-mix(in srgb,var(--mk-mp-d1-text-primary) 15%,transparent)}
#mk-mp-d1 .mk-mp-d1-progress-bar::before,#mk-mp-d1 .mk-mp-d1-volume-slider::before{border-radius:0;background:var(--mk-mp-d1-accent)}
#mk-mp-d1 .mk-mp-d1-progress-bar::-webkit-slider-thumb{width:10px;height:10px;border:0;background:var(--mk-mp-d1-accent);box-shadow:none}
#mk-mp-d1 .mk-mp-d1-volume-slider::-webkit-slider-thumb{width:10px;height:10px;border:0;background:var(--mk-mp-d1-text-primary);box-shadow:none}
#mk-mp-d1 .mk-mp-d1-visualizer{display:none !important}
#mk-mp-d1 .mk-mp-d1-icon-btn.is-active,#mk-mp-d1.mk-mp-pinned .mk-mp-d1-pin-toggle{background:transparent;color:var(--mk-mp-d1-accent)}
#mk-mp-d1 .mk-mp-d1-signature a{color:var(--mk-mp-d1-text-primary);text-decoration:underline;text-underline-offset:2px}
/* inline layout */
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-controls-wrapper{grid-template-columns:auto 1fr auto;grid-template-areas:"play title ctrl" "play time ctrl" "prog prog prog" "sig sig sig";column-gap:14px;row-gap:2px}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-time-info{grid-area:time}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-progress-container{margin-top:12px}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-signature{margin-top:6px}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-right-controls{gap:2px}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-volume-slider{width:60px}
@container (max-width:560px){
 #mk-mp-d1.mk-mp-pinned .mk-mp-d1-controls-wrapper{grid-template-columns:auto 1fr;grid-template-areas:"play title" "play time" "prog prog" "ctrl ctrl" "sig sig"}
 #mk-mp-d1.mk-mp-pinned .mk-mp-d1-right-controls{justify-content:space-between;margin-top:6px}
 #mk-mp-d1.mk-mp-pinned .mk-mp-d1-volume-slider{display:none}
}
CSS,
                ],
            ],
            '__mk_pro_vinyl' => [
                'label' => __('Pro: Vinyl', 'ats-moknah-article-to-speech'),
                'preset' => [
                    'darkBg' => '#1d1512',
                    'darkAccent' => '#e8a45a',
                    'darkText' => '#fbf3ea',
                    'lightBg' => '#fbf4ea',
                    'lightAccent' => '#b8621b',
                    'lightText' => '#2a1d15',
                    'hlStyle' => 'marker',
                    'hlAnimation' => 'slide',
                    'hlColor' => '#e8a45a',
                    'hlTextColor' => '',
                    'hlBold' => '0',
                    'hlThickness' => '3',
                    'hlSpeed' => 'slow',
                    'defaultPin' => 'pinned',
                    'defaultTheme' => 'dark',
                    'visualizerEnabled' => '1',
                    'customCss' => <<<'CSS'
#mk-mp-d1 .mk-mp-d1-icon-btn{border:0;background:transparent;min-width:34px;height:34px;padding:0 8px;border-radius:10px;color:color-mix(in srgb,var(--mk-mp-d1-text-primary) 78%,transparent)}
#mk-mp-d1 .mk-mp-d1-icon-btn:hover{background:color-mix(in srgb,var(--mk-mp-d1-text-primary) 9%,transparent);color:var(--mk-mp-d1-text-primary);transform:none}
#mk-mp-d1 .mk-mp-d1-icon-btn.is-active,#mk-mp-d1.mk-mp-pinned .mk-mp-d1-pin-toggle{background:color-mix(in srgb,var(--mk-mp-d1-accent) 18%,transparent);color:var(--mk-mp-d1-accent);border:0}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-pin-toggle::after{display:none}
#mk-mp-d1 #mk-mp-d1-speed-btn{font-weight:700;font-size:12px}
#mk-mp-d1 .mk-mp-d1-progress-bar::-webkit-slider-thumb{width:12px;height:12px;border:0;background:var(--mk-mp-d1-text-primary);box-shadow:0 0 0 3px color-mix(in srgb,var(--mk-mp-d1-accent) 45%,transparent);transform:scale(0);transition:transform .15s}
#mk-mp-d1 .mk-mp-d1-progress-container:hover .mk-mp-d1-progress-bar::-webkit-slider-thumb{transform:scale(1)}
#mk-mp-d1 .mk-mp-d1-progress-bar::-moz-range-thumb{width:12px;height:12px;border:0;background:var(--mk-mp-d1-text-primary)}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-progress-section,#mk-mp-d1.mk-mp-pinned .mk-mp-d1-track-info{display:contents}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-controls-wrapper{display:grid;align-items:center}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-play-pause{grid-area:play}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-title{grid-area:title;min-width:0}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-progress-container{grid-area:prog}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-signature{grid-area:sig}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-right-controls{grid-area:ctrl;min-width:0}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-volume-wrapper{flex:0 0 auto;max-width:none}

/* ✦ Vinyl */
#mk-mp-d1 .mk-mp-d1-audio-player{border-radius:22px;padding:18px 22px 16px 18px;overflow:hidden;
  background:linear-gradient(120deg,var(--mk-mp-d1-bg) 30%,color-mix(in srgb,var(--mk-mp-d1-bg) 82%,var(--mk-mp-d1-accent)));
  box-shadow:0 22px 50px -26px rgba(40,20,5,.7);border:1px solid color-mix(in srgb,var(--mk-mp-d1-accent) 18%,transparent)}
#mk-mp-d1 .mk-mp-d1-play-pause{position:relative;overflow:hidden;color:#1a1a1a;font-size:15px;padding:0;
  background:radial-gradient(circle,transparent 0 30%,#0e0e0e 31% 33%,transparent 34%),repeating-radial-gradient(circle,#121212 0 1.5px,#1f1f1f 1.5px 3px);
  box-shadow:0 10px 24px -8px rgba(0,0,0,.65),inset 0 0 0 3px #0b0b0b}
#mk-mp-d1 .mk-mp-d1-play-pause::before{content:"";position:absolute;inset:0;border-radius:50%;
  background:conic-gradient(from 20deg,transparent 0 12%,rgba(255,255,255,.14) 16%,transparent 22% 62%,rgba(255,255,255,.1) 66%,transparent 72%)}
#mk-mp-d1 .mk-mp-d1-play-pause::after{content:"";position:absolute;inset:31%;border-radius:50%;
  background:radial-gradient(circle,#1a1a1a 0 7%,transparent 8%),radial-gradient(circle at 50% 22%,rgba(255,255,255,.55) 0 4%,transparent 5%),var(--mk-mp-d1-accent)}
#mk-mp-d1 .mk-mp-d1-play-pause i{position:relative;z-index:1;color:#1a1a1a;text-shadow:0 1px 0 rgba(255,255,255,.3)}
#mk-mp-d1.mk-mp-is-playing .mk-mp-d1-play-pause::after{animation:ats-vinyl 1.8s linear infinite}
#mk-mp-d1.mk-mp-is-playing .mk-mp-d1-play-pause i{opacity:0}
#mk-mp-d1.mk-mp-is-playing .mk-mp-d1-play-pause:hover i{opacity:1}
#mk-mp-d1 .mk-mp-d1-play-pause:hover{background:radial-gradient(circle,transparent 0 30%,#0e0e0e 31% 33%,transparent 34%),repeating-radial-gradient(circle,#121212 0 1.5px,#1f1f1f 1.5px 3px);transform:scale(1.03) rotate(-4deg)}
@keyframes ats-vinyl{to{transform:rotate(360deg)}}
@media (prefers-reduced-motion:reduce){#mk-mp-d1.mk-mp-is-playing .mk-mp-d1-play-pause::after{animation:none}}
#mk-mp-d1 .mk-mp-d1-title{font-size:17px;font-weight:800;letter-spacing:-.2px}
#mk-mp-d1 .mk-mp-d1-progress-bar{height:5px;border-radius:9px}
#mk-mp-d1 .mk-mp-d1-progress-bar::before{border-radius:9px}
#mk-mp-d1 .mk-mp-d1-bar{background:var(--mk-mp-d1-accent);border-radius:9px;opacity:.7}
/* inline layout: big record on the left */
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-controls-wrapper{grid-template-columns:auto 1fr auto;grid-template-areas:"play title time" "play prog prog" "play ctrl ctrl" "play sig sig";column-gap:20px;row-gap:8px}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-play-pause{width:112px;height:112px;margin:-6px 0 -6px -4px}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-time-info{grid-area:time;font-size:12px;opacity:.75}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-right-controls{gap:4px;justify-content:flex-start}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-visualizer{margin-inline-start:auto;order:9;height:22px;overflow:hidden}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-volume-slider{width:70px}
@container (max-width:520px){
 #mk-mp-d1.mk-mp-pinned .mk-mp-d1-controls-wrapper{grid-template-columns:auto 1fr;grid-template-areas:"play title" "play time" "prog prog" "ctrl ctrl" "sig sig";column-gap:14px}
 #mk-mp-d1.mk-mp-pinned .mk-mp-d1-play-pause{width:76px;height:76px;margin:0}
 #mk-mp-d1.mk-mp-pinned .mk-mp-d1-time-info{justify-self:start}
 #mk-mp-d1.mk-mp-pinned .mk-mp-d1-right-controls{justify-content:space-between}
 #mk-mp-d1.mk-mp-pinned .mk-mp-d1-volume-slider{display:none}
}
CSS,
                ],
            ],
            '__mk_pro_island' => [
                'label' => __('Pro: Island', 'ats-moknah-article-to-speech'),
                'preset' => [
                    'darkBg' => '#000000',
                    'darkAccent' => '#32d74b',
                    'darkText' => '#ffffff',
                    'lightBg' => '#ffffff',
                    'lightAccent' => '#0a84ff',
                    'lightText' => '#000000',
                    'hlStyle' => 'pill',
                    'hlAnimation' => 'pop',
                    'hlColor' => '#0a84ff',
                    'hlTextColor' => '#ffffff',
                    'hlBold' => '0',
                    'hlThickness' => '3',
                    'hlSpeed' => 'fast',
                    'defaultPin' => 'pinned',
                    'defaultTheme' => 'dark',
                    'visualizerEnabled' => '1',
                    'customCss' => <<<'CSS'
#mk-mp-d1 .mk-mp-d1-icon-btn{border:0;background:transparent;min-width:34px;height:34px;padding:0 8px;border-radius:10px;color:color-mix(in srgb,var(--mk-mp-d1-text-primary) 78%,transparent)}
#mk-mp-d1 .mk-mp-d1-icon-btn:hover{background:color-mix(in srgb,var(--mk-mp-d1-text-primary) 9%,transparent);color:var(--mk-mp-d1-text-primary);transform:none}
#mk-mp-d1 .mk-mp-d1-icon-btn.is-active,#mk-mp-d1.mk-mp-pinned .mk-mp-d1-pin-toggle{background:color-mix(in srgb,var(--mk-mp-d1-accent) 18%,transparent);color:var(--mk-mp-d1-accent);border:0}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-pin-toggle::after{display:none}
#mk-mp-d1 #mk-mp-d1-speed-btn{font-weight:700;font-size:12px}

/* ✦ Island */
#mk-mp-d1 .mk-mp-d1-audio-player{border-radius:999px;padding:9px 18px 13px 9px;box-shadow:0 18px 40px -16px rgba(0,0,0,.65),0 0 0 1px color-mix(in srgb,var(--mk-mp-d1-text-primary) 10%,transparent)}
#mk-mp-d1.mk-mp-pinned .mk-mp-d1-audio-player{max-width:680px;margin-inline:auto}
#mk-mp-d1 .mk-mp-d1-controls-wrapper{gap:12px;position:static}
#mk-mp-d1 .mk-mp-d1-play-pause{width:44px;height:44px;font-size:14px;color:var(--mk-mp-d1-bg);box-shadow:none}
#mk-mp-d1 .mk-mp-d1-play-pause:hover{transform:scale(1.06);box-shadow:none}
#mk-mp-d1 .mk-mp-d1-progress-section{gap:0}
#mk-mp-d1 .mk-mp-d1-title{font-size:14px;font-weight:700}
#mk-mp-d1 .mk-mp-d1-time-info{font-size:11px;font-weight:600;opacity:.6}
#mk-mp-d1 .mk-mp-d1-signature{font-size:9px}
/* hairline progress along the bottom edge */
#mk-mp-d1 .mk-mp-d1-progress-container{position:absolute;left:66px;right:28px;bottom:5px;width:auto;margin:0;z-index:2}
#mk-mp-d1 .mk-mp-d1-progress-bar{height:3px;border-radius:9px;background:color-mix(in srgb,var(--mk-mp-d1-text-primary) 14%,transparent)}
#mk-mp-d1 .mk-mp-d1-progress-bar::before{border-radius:9px;box-shadow:0 0 8px color-mix(in srgb,var(--mk-mp-d1-accent) 70%,transparent)}
#mk-mp-d1 .mk-mp-d1-progress-bar::-webkit-slider-thumb{width:10px;height:10px;border:0;background:var(--mk-mp-d1-text-primary);box-shadow:none;transform:scale(0)}
#mk-mp-d1 .mk-mp-d1-progress-container:hover .mk-mp-d1-progress-bar::-webkit-slider-thumb{transform:scale(1)}
/* live indicator: 5 bars */
#mk-mp-d1:not(.mk-mp-no-visualizer) .mk-mp-d1-visualizer{display:flex !important;height:18px;padding:0 4px;gap:2px;overflow:hidden;align-items:center}
#mk-mp-d1 .mk-mp-d1-bar:nth-child(n+6){display:none}
#mk-mp-d1 .mk-mp-d1-bar{width:3px;max-height:18px;border-radius:9px;transition:height .1s}
#mk-mp-d1 .mk-mp-d1-right-controls{gap:2px}
#mk-mp-d1 .mk-mp-d1-icon-btn{min-width:30px;height:30px;padding:0 6px;font-size:12px;border-radius:99px}
#mk-mp-d1 .mk-mp-d1-volume-slider{display:none}
@container (max-width:560px){
 #mk-mp-d1 .mk-mp-d1-audio-player{border-radius:26px;padding:12px 14px 16px 12px}
 #mk-mp-d1 .mk-mp-d1-progress-container{left:16px;right:16px;bottom:7px}
 #mk-mp-d1 .mk-mp-d1-controls-wrapper{flex-wrap:wrap;row-gap:10px}
 #mk-mp-d1 .mk-mp-d1-progress-section{width:calc(100% - 56px)}
 #mk-mp-d1 .mk-mp-d1-right-controls{width:100%;justify-content:space-between;padding-bottom:4px}
}
CSS,
                ],
            ],
        ];
    }

    /**
     * Custom CSS from the Player Design page. CSS only: HTML/script can't get in,
     * and it can't close the <style> tag it is printed in.
     */
    /** Highlighter design defaults (the look before 1.4.2, so existing sites keep it until they change it). */
    public const HIGHLIGHTER_DEFAULTS = [
        'hlStyle' => 'underline',
        'hlAnimation' => 'pulse',
        'hlColor' => '#f6a21f',
        'hlTextColor' => '#000000',
        'hlBold' => '1',
        'hlThickness' => '3',
        'hlSpeed' => 'normal',
    ];

    /** Clean highlighter fields from a preset (falls back to the defaults). */
    public static function sanitizeHighlighter(array $preset): array
    {
        $d = self::HIGHLIGHTER_DEFAULTS;
        $pick = static function ($value, array $allowed, string $default): string {
            $value = (string)$value;
            return in_array($value, $allowed, true) ? $value : $default;
        };
        return [
            'hlStyle' => $pick($preset['hlStyle'] ?? '', ['underline', 'marker', 'pill', 'box', 'glow', 'text'], $d['hlStyle']),
            'hlAnimation' => $pick($preset['hlAnimation'] ?? '', ['slide', 'fade', 'pop', 'pulse', 'none'], $d['hlAnimation']),
            'hlColor' => sanitize_hex_color((string)($preset['hlColor'] ?? '')) ?: $d['hlColor'],
            // '' = keep the page's text color
            'hlTextColor' => array_key_exists('hlTextColor', $preset) && (string)$preset['hlTextColor'] === ''
                ? ''
                : (sanitize_hex_color((string)($preset['hlTextColor'] ?? '')) ?: $d['hlTextColor']),
            'hlBold' => (($preset['hlBold'] ?? $d['hlBold']) === '0') ? '0' : '1',
            'hlThickness' => (string)max(1, min(6, (int)($preset['hlThickness'] ?? $d['hlThickness']))),
            'hlSpeed' => $pick($preset['hlSpeed'] ?? '', ['fast', 'normal', 'slow'], $d['hlSpeed']),
        ];
    }

    /** Settings passed to the front-end highlighter (moknah-highlighter.js). */
    public static function highlighterStyles(array $preset): array
    {
        $h = self::sanitizeHighlighter($preset);
        return [
            'style' => $h['hlStyle'],
            'animation' => $h['hlAnimation'],
            'color' => $h['hlColor'],
            'textColor' => $h['hlTextColor'],
            'bold' => $h['hlBold'],
            'thickness' => $h['hlThickness'],
            'speed' => $h['hlSpeed'],
        ];
    }

    public static function sanitizeCustomCss(string $css, int $max = 30000): string
    {
        $css = wp_strip_all_tags($css);
        $css = str_replace('<', '', $css); // never needed in CSS ('>' is kept: child combinator)
        $css = preg_replace('~</?\s*style~i', '', $css);
        $css = preg_replace('~expression\s*\(~i', '', $css);           // old IE JS-in-CSS
        $css = preg_replace('~javascript\s*:~i', '', $css);
        return mb_substr(trim((string)$css), 0, $max);
    }

    private static function sanitizePlayerPresetPayload($preset): array
    {
        if (!is_array($preset)) {
            return [];
        }

        $hex = static function ($value, $fallback) {
            $color = sanitize_hex_color((string)$value);
            return $color ?: $fallback;
        };

        $legacy_bg_image = esc_url_raw((string)($preset['bgImageUrl'] ?? ''));
        $bg_image_use_same = (($preset['bgImageUseSame'] ?? '1') === '0') ? '0' : '1';
        $bg_image_dark = esc_url_raw((string)($preset['bgImageDarkUrl'] ?? $legacy_bg_image));
        $bg_image_light = esc_url_raw((string)($preset['bgImageLightUrl'] ?? ($bg_image_use_same === '1' ? $bg_image_dark : $legacy_bg_image)));
        $bg_image_min_width = max(0, min(2000, intval($preset['bgImageMinWidth'] ?? 712)));
        $floating_stop_location = (string)($preset['floatingStopLocation'] ?? 'bottom-left');
        if (!in_array($floating_stop_location, ['bottom-left', 'bottom-right', 'top-left', 'top-right'], true)) {
            $floating_stop_location = 'bottom-left';
        }
        $default_pin_raw = (string)($preset['defaultPin'] ?? 'unpinned');
        $default_speed_raw = (string)($preset['defaultSpeed'] ?? '1');
        $car_mode_columns_desktop_raw = (string)($preset['carModeColumnsDesktop'] ?? '2');
        $car_mode_columns_mobile_raw = (string)($preset['carModeColumnsMobile'] ?? '1');
        $car_mode_columns_desktop = in_array($car_mode_columns_desktop_raw, ['1', '2'], true) ? $car_mode_columns_desktop_raw : '2';
        $car_mode_columns_mobile = in_array($car_mode_columns_mobile_raw, ['1', '2'], true) ? $car_mode_columns_mobile_raw : '1';
        $car_mode_button_radius = max(0, min(48, intval($preset['carModeButtonRadius'] ?? 16)));
        $car_mode_button_min_height = max(44, min(240, intval($preset['carModeButtonMinHeight'] ?? 90)));
        $car_mode_main_button_min_height = max(84, min(320, intval($preset['carModeMainButtonMinHeight'] ?? 180)));

        return [
            'message' => sanitize_text_field((string)($preset['message'] ?? 'Listen to the article')),
            'darkBg' => $hex($preset['darkBg'] ?? '', '#000000'),
            'darkAccent' => $hex($preset['darkAccent'] ?? '', '#ea8606'),
            'darkText' => $hex($preset['darkText'] ?? '', '#ffffff'),
            'lightBg' => $hex($preset['lightBg'] ?? '', '#ffffff'),
            'lightAccent' => $hex($preset['lightAccent'] ?? '', '#ea8606'),
            'lightText' => $hex($preset['lightText'] ?? '', '#000000'),
            'defaultPin' => in_array($default_pin_raw, ['pinned', 'unpinned'], true) ? $default_pin_raw : 'unpinned',
            'defaultFollow' => (($preset['defaultFollow'] ?? '1') === '0') ? '0' : '1',
            'defaultTheme' => (($preset['defaultTheme'] ?? 'dark') === 'light') ? 'light' : 'dark',
            'defaultSpeed' => in_array($default_speed_raw, ['0.5', '0.75', '1', '1.25', '1.5', '1.75', '2'], true) ? $default_speed_raw : '1',
            'showPin' => (($preset['showPin'] ?? '1') === '0') ? '0' : '1',
            'showFollow' => (($preset['showFollow'] ?? '1') === '0') ? '0' : '1',
            'showTheme' => (($preset['showTheme'] ?? '1') === '0') ? '0' : '1',
            'showSpeed' => (($preset['showSpeed'] ?? '1') === '0') ? '0' : '1',
            'showFloatingStop' => (($preset['showFloatingStop'] ?? '1') === '0') ? '0' : '1',
            'floatingStopLocation' => $floating_stop_location,
            'visualizerEnabled' => (($preset['visualizerEnabled'] ?? '1') === '0') ? '0' : '1',
            'bgImageEnabled' => (($preset['bgImageEnabled'] ?? '0') === '1') ? '1' : '0',
            'bgImageUseSame' => $bg_image_use_same,
            'bgImageDarkUrl' => $bg_image_dark,
            'bgImageLightUrl' => $bg_image_light,
            'bgImageMinWidth' => (string)$bg_image_min_width,
            'bgImageUrl' => $bg_image_dark,
            'iconPlay' => sanitize_text_field((string)($preset['iconPlay'] ?? 'fas fa-play')),
            'iconPause' => sanitize_text_field((string)($preset['iconPause'] ?? 'fas fa-pause')),
            'iconVolume' => sanitize_text_field((string)($preset['iconVolume'] ?? 'fas fa-volume-up')),
            'iconPin' => sanitize_text_field((string)($preset['iconPin'] ?? 'fas fa-thumbtack')),
            'iconFollow' => sanitize_text_field((string)($preset['iconFollow'] ?? 'fas fa-highlighter')),
            'iconTheme' => sanitize_text_field((string)($preset['iconTheme'] ?? 'fas fa-moon')),
            'customCss' => self::sanitizeCustomCss((string)($preset['customCss'] ?? '')),
            // Full replacement for assets/css/mk-mp-d1.css ('' = use the plugin's file).
            'baseCss' => self::sanitizeCustomCss((string)($preset['baseCss'] ?? ''), self::BASE_CSS_MAX),
            'baseCssVersion' => preg_replace('/[^a-f0-9]/', '', (string)($preset['baseCssVersion'] ?? '')),
            'showCarModeToggle' => (($preset['showCarModeToggle'] ?? '1') === '0') ? '0' : '1',
            'carModeAutoFullscreen' => (($preset['carModeAutoFullscreen'] ?? '1') === '0') ? '0' : '1',
            'carModeAutoplayDefault' => (($preset['carModeAutoplayDefault'] ?? '0') === '1') ? '1' : '0',
            'carModeRememberAutoplay' => (($preset['carModeRememberAutoplay'] ?? '1') === '0') ? '0' : '1',
            'carModeExitOnEscape' => (($preset['carModeExitOnEscape'] ?? '1') === '0') ? '0' : '1',
            'carModeExitOnFullscreenExit' => (($preset['carModeExitOnFullscreenExit'] ?? '1') === '0') ? '0' : '1',
            'carModeShowPrevNext' => (($preset['carModeShowPrevNext'] ?? '1') === '0') ? '0' : '1',
            'carModeShowSpeed' => (($preset['carModeShowSpeed'] ?? '1') === '0') ? '0' : '1',
            'carModeShowAutoplay' => (($preset['carModeShowAutoplay'] ?? '1') === '0') ? '0' : '1',
            'carModeShowOff' => (($preset['carModeShowOff'] ?? '1') === '0') ? '0' : '1',
            'carModeOverlayBg' => $hex($preset['carModeOverlayBg'] ?? '', '#000000'),
            'carModeButtonBg' => $hex($preset['carModeButtonBg'] ?? '', '#2e2e2e'),
            'carModeButtonText' => $hex($preset['carModeButtonText'] ?? '', '#ffffff'),
            'carModeButtonBorder' => $hex($preset['carModeButtonBorder'] ?? '', '#ffffff'),
            'carModeMainButtonBg' => $hex($preset['carModeMainButtonBg'] ?? '', '#ea8606'),
            'carModeMainButtonText' => $hex($preset['carModeMainButtonText'] ?? '', '#ffffff'),
            'carModeButtonRadius' => (string)$car_mode_button_radius,
            'carModeButtonMinHeight' => (string)$car_mode_button_min_height,
            'carModeMainButtonMinHeight' => (string)$car_mode_main_button_min_height,
            'carModeColumnsDesktop' => $car_mode_columns_desktop,
            'carModeColumnsMobile' => $car_mode_columns_mobile,
        ] + self::sanitizeHighlighter($preset);
    }

    public static function ajaxPublishPlayerPreset(): void
    {
        if (!check_ajax_referer('atsmoknah_player_design', 'nonce', false)) {
            wp_send_json_error(['message' => __('Security check failed.', 'ats-moknah-article-to-speech')], 403);
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('You are not allowed to publish player design.', 'ats-moknah-article-to-speech')], 403);
        }

        $preset = isset($_POST['preset']) ? json_decode(wp_unslash((string)$_POST['preset']), true) : null;
        $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash((string)$_POST['name'])) : '';
        $sanitized = self::sanitizePlayerPresetPayload($preset);
        if (empty($sanitized)) {
            wp_send_json_error(['message' => __('Invalid preset payload.', 'ats-moknah-article-to-speech')], 400);
        }

        self::registerPlayerMessageString((string)($sanitized['message'] ?? ''));

        update_option('ats_moknah_published_player_preset', $sanitized, false);
        update_option('ats_moknah_published_player_preset_name', $name, false);
        wp_send_json_success(['message' => __('Preset published successfully.', 'ats-moknah-article-to-speech')]);
    }

    private static function allowedPlayerHtml(): array
    {
        return [
            'div' => ['class' => true, 'id' => true, 'style' => true, 'role' => true, 'aria-label' => true, 'aria-hidden' => true, 'data-article-title'=> true, 'data-prev-post-url' => true, 'data-next-post-url' => true, 'data-play-label' => true, 'data-pause-label' => true,
                    'data-post-id' => true, 'data-voice-id' => true, 'data-track-token' => true, 'data-resume' => true, 'data-resume-label' => true, 'data-minutes-label' => true, 'data-listen-label' => true, 'data-error-label' => true],
            'button' => ['class' => true, 'id' => true, 'type' => true, 'aria-label' => true, 'aria-disabled' => true, 'aria-pressed' => true, 'disabled' => true, 'data-on-label' => true, 'data-off-label' => true],
            'i' => ['class' => true, 'id' => true],
            'input' => ['type' => true, 'class' => true, 'id' => true, 'value' => true, 'step' => true, 'min' => true, 'max' => true],
            'span' => ['id' => true, 'class' => true, 'role' => true, 'aria-live' => true, 'aria-hidden' => true],
            'audio' => ['id' => true, 'src' => true, 'controls' => true, 'preload' => true],
            'a' => ['href' => true, 'target' => true, 'rel' => true],
        ];
    }

    public static function renderThemePreviewFrame(): void
    {
        if (!isset($_GET['ats_moknah_theme_preview']) || $_GET['ats_moknah_theme_preview'] !== '1') {
            return;
        }

        $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
        if (!is_user_logged_in() || !current_user_can('manage_options') || !wp_verify_nonce($nonce, 'ats_moknah_theme_preview')) {
            wp_die(esc_html__('You are not allowed to access this preview.', 'ats-moknah-article-to-speech'));
        }

        nocache_headers();

        $did_switch_locale = false;
        if (function_exists('switch_to_locale')) {
            $did_switch_locale = switch_to_locale('en_US');
        }

        wp_enqueue_style('ats-mini-icons', ATS_MOKNAH_URL . 'assets/vendor/fontawesome/style.css', [], '1.0');
        wp_enqueue_style('mk-mp-d1', ATS_MOKNAH_URL . 'assets/css/mk-mp-d1.css', [], filemtime(ATS_MOKNAH_PATH . 'assets/css/mk-mp-d1.css'));
        // Listening time chip, loading/error states and the labelled floating button (as on the site).
        wp_enqueue_style('mk-mp-d1-engage', ATS_MOKNAH_URL . 'assets/css/mk-mp-d1-engage.css', ['mk-mp-d1'], filemtime(ATS_MOKNAH_PATH . 'assets/css/mk-mp-d1-engage.css'));
        wp_enqueue_script('moknah-highlighter', ATS_MOKNAH_URL . 'assets/js/moknah-highlighter.js', [], filemtime(ATS_MOKNAH_PATH . 'assets/js/moknah-highlighter.js'), true);
        wp_enqueue_script('mk-mp-d1', ATS_MOKNAH_URL . 'assets/js/mk-mp-d1.js', ['jquery'], filemtime(ATS_MOKNAH_PATH . 'assets/js/mk-mp-d1.js'), true);

        $template_path = ATS_MOKNAH_PATH . 'templates/mk-mp-player-template.html';
        $template = file_exists($template_path) ? (string) file_get_contents($template_path) : '';
        $player_html = '';
        if ($template !== '') {
            $template = str_replace(
                [
                    '{{audio_url}}',
                    '{{listen_to_article}}',
                    '{{prev_post_url}}',
                    '{{next_post_url}}',
                    '{{car_mode_on_label}}',
                    '{{car_mode_group_label}}',
                    '{{now_playing_label}}',
                    '{{play_audio_label}}',
                    '{{pause_audio_label}}',
                    '{{previous_post_label}}',
                    '{{next_post_label}}',
                    '{{previous_post_short_label}}',
                    '{{next_post_short_label}}',
                    '{{speed_label}}',
                    '{{autoplay_label}}',
                    '{{autoplay_on_label}}',
                    '{{autoplay_off_label}}',
                    '{{car_mode_off_label}}',
                    '{{car_mode_off_short_label}}',
                    '{{signature_prefix}}',
                    '{{signature_link_text}}',
                    // 1.5.0 placeholders (same as the front end; the preview has no post, so no tracking or resume).
                    '{{article_title}}',
                    '{{post_id}}',
                    '{{voice_id}}',
                    '{{track_token}}',
                    '{{resume_enabled}}',
                    '{{resume_label}}',
                    '{{duration_text}}',
                    '{{listen_time}}',
                    '{{listen_pill_text}}',
                    '{{minutes_label}}',
                    '{{listen_label}}',
                    '{{error_label}}',
                ],
                [
                    esc_url(self::PREVIEW_TEST_AUDIO_URL),
                    esc_html__('Listen to the article', 'ats-moknah-article-to-speech'),
                    '',
                    '',
                    esc_html__('Enable car mode', 'ats-moknah-article-to-speech'),
                    esc_html__('Car Mode', 'ats-moknah-article-to-speech'),
                    esc_html__('Now Playing', 'ats-moknah-article-to-speech'),
                    esc_html__('Play audio', 'ats-moknah-article-to-speech'),
                    esc_html__('Pause audio', 'ats-moknah-article-to-speech'),
                    esc_html__('Go to previous post', 'ats-moknah-article-to-speech'),
                    esc_html__('Go to next post', 'ats-moknah-article-to-speech'),
                    esc_html__('Previous', 'ats-moknah-article-to-speech'),
                    esc_html__('Next', 'ats-moknah-article-to-speech'),
                    esc_html__('Playback speed', 'ats-moknah-article-to-speech'),
                    esc_html__('Autoplay', 'ats-moknah-article-to-speech'),
                    esc_html__('Autoplay On', 'ats-moknah-article-to-speech'),
                    esc_html__('Autoplay Off', 'ats-moknah-article-to-speech'),
                    esc_html__('Exit car mode', 'ats-moknah-article-to-speech'),
                    esc_html__('Exit', 'ats-moknah-article-to-speech'),
                    esc_html__('AI Voice Generated by', 'ats-moknah-article-to-speech'),
                    esc_html__('Moknah.io', 'ats-moknah-article-to-speech'),
                    esc_html__('Dummy Preview Article', 'ats-moknah-article-to-speech'),
                    '0',
                    '',
                    '',
                    '0',
                    esc_attr__('Continue listening', 'ats-moknah-article-to-speech'),
                    '0:00',
                    // Filled in by the player from the audio's length.
                    '',
                    esc_html__('Listen', 'ats-moknah-article-to-speech'),
                    /* translators: %s: number of minutes of audio, e.g. 4 */
                    esc_attr__('%s min', 'ats-moknah-article-to-speech'),
                    esc_attr__('Listen', 'ats-moknah-article-to-speech'),
                    esc_attr__('Couldn’t load the audio. Tap play to try again.', 'ats-moknah-article-to-speech'),
                ],
                $template
            );
            $player_html = wp_kses($template, self::allowedPlayerHtml());
        }

        $skipped_selectors = get_option('ats_moknah_skipped_selectors', []);
        try {
            if (!is_array($skipped_selectors)) {
                $skipped_selectors = explode(',', (string)$skipped_selectors);
            }
            $skipped_selectors = array_map(function ($selector) {
                return sanitize_html_class(ltrim(trim((string)$selector), '.'));
            }, $skipped_selectors);
            $skipped_selectors = array_values(array_filter($skipped_selectors));
            $skipped_selectors[] = 'highlighter-skip';
            $skipped_selectors = array_values(array_unique($skipped_selectors));
        } catch (\Exception $e) {
            $skipped_selectors = ['highlighter-skip'];
        }

        $preview_inline_config = [
            'srtSrc' => esc_url_raw(self::PREVIEW_TEST_SRT_URL),
            'contentSelector' => '.post',
            'audioID' => 'mk-mp-d1-audio',
            'skipClasses' => $skipped_selectors,
            'debug' => false,
            // The Player Design screen updates these live while you edit.
            'styles' => self::highlighterStyles([]),
        ];
        $preview_inline_js = 'window.MoknahTTS.init(' . wp_json_encode($preview_inline_config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ');';
        wp_add_inline_script('mk-mp-d1', $preview_inline_js);

        $preview_body_classes = get_body_class('ats-moknah-theme-preview');
        $preview_body_classes = array_values(array_filter($preview_body_classes, function ($class) {
            return $class !== 'rtl';
        }));
        $preview_paragraphs = [
            __('This extended preview article helps you test how the pinned player behaves during long reading sessions.', 'ats-moknah-article-to-speech'),
            __('Scroll down until the player leaves the viewport, then verify the floating play/pause rescue button appears in the configured screen position.', 'ats-moknah-article-to-speech'),
            __('Use this area to validate spacing, contrast, and readability across dark and light theme modes with your current design preset.', 'ats-moknah-article-to-speech'),
            __('The preview runs inside your active WordPress setup so theme styles, typography, and global CSS can affect the player as they do on real pages.', 'ats-moknah-article-to-speech'),
            __('Try different device widths from the toolbar to confirm controls remain reachable and do not overlap article text on mobile breakpoints.', 'ats-moknah-article-to-speech'),
            __('If your site uses aggressive sticky headers or custom animations, this longer content makes those interactions easier to catch before publishing.', 'ats-moknah-article-to-speech'),
            __('Keep scrolling to reach the footer section and validate that the floating rescue button remains visible while the main player is out of view.', 'ats-moknah-article-to-speech'),
            __('After testing, return to Design Controls to adjust visibility options and preferred corner position for the floating button.', 'ats-moknah-article-to-speech'),
        ];

        ?>
        <!doctype html>
        <html lang="en-US" dir="ltr">
        <head>
            <meta charset="<?php bloginfo('charset'); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <style>
                .ats-preview-main {
                    max-width: min(920px, 92vw);
                    margin: 32px auto;
                    padding: 0 16px;
                }
                .ats-preview-site-header,
                .ats-preview-site-footer {
                    max-width: min(1160px, 96vw);
                    margin: 0 auto;
                    padding: 16px;
                }
                .ats-preview-site-header {
                    border-bottom: 1px solid rgba(127, 127, 127, 0.25);
                    margin-top: 8px;
                }
                .ats-preview-site-footer {
                    border-top: 1px solid rgba(127, 127, 127, 0.25);
                    margin-top: 40px;
                    margin-bottom: 24px;
                }
                .ats-preview-site-footer .ats-preview-footer-columns {
                    display: grid;
                    gap: 16px;
                    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
                }
            </style>
            <?php wp_head(); ?>
        </head>
        <body class="<?php echo esc_attr(implode(' ', $preview_body_classes)); ?>" dir="ltr">
        <?php wp_body_open(); ?>
        <div id="page" class="site ats-moknah-theme-preview-page">
            <header class="site-header ats-preview-site-header highlighter-skip">
                <strong><?php esc_html_e('Theme Preview Header', 'ats-moknah-article-to-speech'); ?></strong>
                <p><?php esc_html_e('This generic header helps simulate common theme structure while still using your active site styles.', 'ats-moknah-article-to-speech'); ?></p>
            </header>
            <div class="wp-site-blocks">
                <main id="primary" class="site-main ats-preview-main">
                    <article class="post type-post status-publish" style="direction: ltr!important;">
                        <header class="entry-header">
                            <h1 class="entry-title"><?php esc_html_e('Dummy Preview Article', 'ats-moknah-article-to-speech'); ?></h1>
                            <div class="entry-meta"><span class="byline"><?php esc_html_e('By ATS Moknah', 'ats-moknah-article-to-speech'); ?></span></div>
                        </header>

                        <?php if ($player_html !== ''): ?>
                            <div class="mk-mp-player-wrapper">
                                <?php echo $player_html; ?>
                            </div>
                        <?php endif; ?>

                        <div class="entry-content">
                            <?php foreach ($preview_paragraphs as $paragraph): ?>
                                <p><?php echo esc_html($paragraph); ?></p>
                            <?php endforeach; ?>
                        </div>
                    </article>
                </main>
                <footer class="site-footer ats-preview-site-footer highlighter-skip">
                    <div class="ats-preview-footer-columns">
                        <section>
                            <h2><?php esc_html_e('Footer Area', 'ats-moknah-article-to-speech'); ?></h2>
                            <p><?php esc_html_e('Use this section to test long-scroll behavior and confirm floating controls remain easy to reach.', 'ats-moknah-article-to-speech'); ?></p>
                        </section>
                        <section>
                            <h2><?php esc_html_e('Preview Tips', 'ats-moknah-article-to-speech'); ?></h2>
                            <p><?php esc_html_e('Pin the player, scroll down, and verify the floating play/pause button appears only when the player is out of view.', 'ats-moknah-article-to-speech'); ?></p>
                        </section>
                    </div>
                </footer>
            </div>
        </div>
        <?php wp_footer(); ?>
        </body>
        </html>
        <?php
        if ($did_switch_locale && function_exists('restore_previous_locale')) {
            restore_previous_locale();
        }
        exit;
    }
}
