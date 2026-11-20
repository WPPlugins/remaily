/**
 * The draft part of the front script, a file of its own: loaded by form.js only for a form that needs it
 */
import { setupDraft } from '../draft.js';

(window.remailyParts ||= {}).draft = { setupDraft };
