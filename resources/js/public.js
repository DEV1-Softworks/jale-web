// The only script a client page loads, and only while a charge is waiting:
// the countdown and the question "has anything changed?". No service worker
// and nothing of the worker's app.
import Alpine from '@alpinejs/csp';
import countdown from './countdown';
import paymentStatus from './payment-status';

Alpine.data('countdown', countdown);
Alpine.data('paymentStatus', paymentStatus);

Alpine.start();
