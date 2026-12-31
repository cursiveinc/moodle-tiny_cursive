// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Captured key events waiting in localStorage to be saved to Moodle.
 *
 * Typing goes on while a save is in progress, so a finished save removes only the events it
 * sent, and one buffer is never sent by two saves at once.
 *
 * @module     tiny_cursive/capture_buffer
 * @copyright  2026 Cursive Technology, Inc. <info@cursivetechnology.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** @type {Map<string, Promise<boolean>>} Saves in progress, by buffer name. */
const saves = new Map();

/**
 * Add an event to the end of a buffer.
 *
 * @param {string} name Buffer name.
 * @param {Object} event
 */
export const append = (name, event) => {
    const events = JSON.parse(localStorage.getItem(name)) || [];
    events.push(event);
    localStorage.setItem(name, JSON.stringify(events));
};

/**
 * Remove the events that were sent, keeping any added since.
 *
 * @param {string} name Buffer name.
 * @param {string} sent The buffer as it was when it was sent.
 */
const removeSent = (name, sent) => {
    const current = localStorage.getItem(name);
    // Events are only ever added at the end, so the buffer still starts with what was sent unless
    // another tab has already removed it.
    if (!current || !current.startsWith(sent.slice(0, -1))) {
        return;
    }
    const rest = JSON.parse(current).slice(JSON.parse(sent).length);
    if (rest.length) {
        localStorage.setItem(name, JSON.stringify(rest));
    } else {
        localStorage.removeItem(name);
    }
};

/**
 * Save a buffer once. Joins the save already in progress, if there is one.
 *
 * @param {string} name Buffer name.
 * @param {function(string): Promise} send Sends the events; rejects when they were not saved.
 * @returns {Promise<boolean>} Whether events were saved. Never rejects.
 */
export const save = (name, send) => {
    if (saves.has(name)) {
        return saves.get(name);
    }
    const data = localStorage.getItem(name);
    if (!data) {
        return Promise.resolve(false);
    }
    const saving = (async() => {
        try {
            await send(data);
            removeSent(name, data);
            return true;
        } catch (error) {
            window.console.error('Error submitting data:', error);
            return false;
        } finally {
            saves.delete(name);
        }
    })();
    saves.set(name, saving);
    return saving;
};

/**
 * Save until the buffer is empty, for use before the page is left.
 *
 * Stops at the first save that fails, so that a lost connection cannot hold up a submission. The
 * events stay in the buffer.
 *
 * @param {string} name Buffer name.
 * @param {function(string): Promise} send Sends the events; rejects when they were not saved.
 * @returns {Promise<void>} Never rejects.
 */
export const flush = async(name, send) => {
    let saved = true;
    while (saved && localStorage.getItem(name)) {
        // Each save has to finish before what is left can be sent.
        saved = await save(name, send);
    }
};
