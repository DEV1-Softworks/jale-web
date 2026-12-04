// The CSP build: it parses expressions itself instead of building
// functions from strings, so the policy needs no 'unsafe-eval'.
import Alpine from '@alpinejs/csp';
import countdown from './countdown';
import flash from './flash';
import installPrompt from './install-prompt';
import modal from './modal';
import paymentStatus from './payment-status';
import quoteEditor from './quote-editor';
import registerServiceWorker from './service-worker';

window.Alpine = Alpine;

Alpine.data('countdown', countdown);
Alpine.data('flash', flash);
Alpine.data('installPrompt', installPrompt);
Alpine.data('modal', modal);
Alpine.data('paymentStatus', paymentStatus);
Alpine.data('quoteEditor', quoteEditor);

Alpine.start();

registerServiceWorker();
