<?php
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

namespace local_icpro\local;

use local_icpro\gradebook\embedded_sync;

/**
 * Player for H5P in the texts of pages, books, lessons and labels.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class embedded_player extends base_player {
    /** @var bool Whether the package is part of the activity and open for the current person. */
    private bool $allowed;

    /**
     * Constructor.
     *
     * @param \cm_info $cm
     * @param string $url Address of the package.
     */
    public function __construct(
        \cm_info $cm,
        /** @var string Address of the package. */
        private string $url
    ) {
        parent::__construct($cm);
        $this->allowed = embedded_sync::item($cm, $url) !== null;
    }

    #[\Override]
    public function render(\renderer_base $output): string {
        $config = config::get($this->cm->id);
        if (!$config->embedded || !$this->allowed || !config::site_enabled()) {
            redirect(new \moodle_url('/h5p/embed.php', ['url' => $this->url, 'icpro' => 0]));
        }
        $none = (object) ['frame' => false, 'export' => false, 'embed' => false, 'copyright' => false];
        $loaded = $this->load(new \moodle_url($this->url), $none, $config, 1);
        $loaded->index = 0;
        $loaded->number = 1;
        $loaded->first = true;
        return $this->page($output, ['items' => [$loaded], 'title' => $loaded->title], [
            'mode' => 'embedded',
            'url' => $this->url,
            'items' => [$loaded->cid],
            'state' => new \stdClass(),
            'single' => false,
            'offline' => true,
            'telemetry' => false,
            'lockdown' => 0,
            'remediate' => false,
            'worked' => 0,
        ]);
    }
}
