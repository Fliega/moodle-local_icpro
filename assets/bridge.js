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
 * Keeps a list of all contents that H5P creates, so that the player can listen to videos and recorders inside of others.
 *
 * Loaded by H5P itself together with the scripts of the content types, therefore no AMD module.
 *
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
(function(H5P) {
    if (!H5P || H5P.icpro) {
        return;
    }
    var create = H5P.newRunnable;
    H5P.icpro = [];
    H5P.newRunnable = function(library, contentId, attachTo, skipResize, extras) {
        if (extras && library && library.userDatas && library.userDatas.state) {
            // H5P leaves the saved state out when it does not save by itself, and here the player saves.
            extras.previousState = library.userDatas.state;
        }
        var instance = create.apply(this, arguments);
        if (instance && library && library.library) {
            if (library.params && library.params.behaviour && library.params.behaviour.icproshield) {
                // Without marked words, the task would count as answered from the start.
                instance.getAnswerGiven = function() {
                    return Boolean(this.isAnswered);
                };
            }
            H5P.icpro.push({
                name: library.library.split(' ')[0],
                id: library.subContentId || '',
                instance: instance
            });
        }
        return instance;
    };
})(window.H5P);
