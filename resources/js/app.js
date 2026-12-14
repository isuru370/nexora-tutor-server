import Alpine from 'alpinejs';
import { cardDesigner, cardDownloader } from './cards';
import { attendanceVoice, voiceSettings } from './attendance-voice';

// Alpine.js: small interactive parts of the web panel (class form, card designer ...)
window.Alpine = Alpine;
Alpine.data('cardDesigner', cardDesigner);
Alpine.data('cardDownloader', cardDownloader);
Alpine.data('voiceSettings', voiceSettings);
window.attendanceVoice = attendanceVoice;
Alpine.start();
