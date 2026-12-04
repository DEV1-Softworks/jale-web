import Alpine from 'alpinejs';
import quoteEditor from './quote-editor';

window.Alpine = Alpine;

Alpine.data('quoteEditor', quoteEditor);

Alpine.start();
