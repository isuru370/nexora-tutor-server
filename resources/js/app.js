import Alpine from 'alpinejs';
import { cardDesigner, cardDownloader } from './cards';
import { attendanceVoice, voiceSettings } from './attendance-voice';
import { attendanceScanner } from './attendance';

// Alpine.js: small interactive parts of the web panel (class form, card designer ...)
window.Alpine = Alpine;
Alpine.data('cardDesigner', cardDesigner);
Alpine.data('cardDownloader', cardDownloader);
Alpine.data('voiceSettings', voiceSettings);
Alpine.data('attendanceScanner', attendanceScanner);
window.attendanceVoice = attendanceVoice;
Alpine.start();
