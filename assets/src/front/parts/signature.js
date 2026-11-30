/**
 * The signature part of the front script, a file of its own: loaded by form.js only for a form with a Signature field
 */
import { setupSignatures } from '../signature.js';

(window.remailyParts ||= {}).signature = { setupSignatures };
