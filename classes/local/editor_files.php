<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_learnwise\local;

use local_learnwise\api_exception;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/filelib.php');
require_once($CFG->libdir . '/formslib.php');
require_once($CFG->dirroot . '/repository/lib.php'); // FILE_INTERNAL.

/**
 * Files embedded in the HTML of editor fields as data URIs.
 *
 * A data URI (data:image/png;base64,...) in a src, href or poster attribute becomes a file of the
 * draft area of the editor, within the limits of the editor, and the attribute links the draft
 * file instead. Saving the draft area, as the edit form does with file_save_draft_area_files(),
 * then moves the file to the file area of the field and turns the link into @@PLUGINFILE@@.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class editor_files {
    /** @var int Longest file name taken from an alt text, without the extension. */
    const MAX_NAME = 100;

    /** @var string Attributes that hold a data URI, as regular expression. */
    const ATTRIBUTE = '~(\s(?:src|href|poster)\s*=\s*)(["\'])\s*(data:[^"\']*?)\s*\2~i';

    /**
     * Whether HTML holds a data URI in an attribute this class stores.
     *
     * @param string $html
     * @return bool
     */
    public static function has_data_uris($html) {
        return stripos((string) $html, 'data:') !== false && preg_match(self::ATTRIBUTE, $html);
    }

    /**
     * Store the data URIs of HTML as files of a draft area, and link the draft files instead.
     *
     * The file name is the alt text of the tag, or else the SHA-1 hash of the content, with the
     * extension of the media type. A file of the same name and content is used again.
     *
     * @param string $html
     * @param int $draftitemid Draft item id of the editor, of the current user.
     * @param array $options Editor options: maxfiles, maxbytes, areamaxbytes and return_types.
     * @param string $field The field, for errors.
     * @return string The HTML.
     */
    public static function store_data_uris($html, $draftitemid, array $options, $field) {
        if (!self::has_data_uris($html)) {
            return $html;
        }
        $result = preg_replace_callback('~<[a-z][a-z0-9-]*\b[^>]*>~i', function ($tag) use ($draftitemid, $options, $field) {
            $alt = '';
            if (preg_match('~\salt\s*=\s*(["\'])(.*?)\1~is', $tag[0], $match)) {
                $alt = html_entity_decode($match[2], ENT_QUOTES, 'UTF-8');
            }
            return preg_replace_callback(self::ATTRIBUTE, function ($attribute) use ($draftitemid, $options, $field, $alt) {
                $url = self::store(html_entity_decode($attribute[3], ENT_QUOTES, 'UTF-8'), $alt, $draftitemid, $options, $field);
                return $attribute[1] . $attribute[2] . $url . $attribute[2];
            }, $tag[0]);
        }, $html);
        if ($result === null) {
            throw api_exception::field($field, 'the HTML is too large to read its data URIs');
        }
        return $result;
    }

    /**
     * Store the data URIs of HTML as files of a file area, for a field saved without an edit form.
     * Files of the area that the HTML no longer links are removed.
     *
     * @param string $html
     * @param \context $context
     * @param string $component
     * @param string $filearea
     * @param int $itemid
     * @param array $options Editor options, as the edit page of the field uses them.
     * @param string $field The field, for errors.
     * @return string The HTML, with @@PLUGINFILE@@ links to the stored files.
     */
    public static function save_to_area($html, $context, $component, $filearea, $itemid, array $options, $field) {
        $draftitemid = 0;
        file_prepare_draft_area($draftitemid, $context->id, $component, $filearea, $itemid, $options);
        $html = self::store_data_uris($html, $draftitemid, $options, $field);
        self::remove_unused_files($html, $draftitemid);
        return file_save_draft_area_files($draftitemid, $context->id, $component, $filearea, $itemid, $options, $html);
    }

    /**
     * Remove the files of a draft area that HTML does not link, so saving the area removes them from the field.
     *
     * The HTML links a file of the area as @@PLUGINFILE@@/path/name, or as a draft file URL of the area.
     *
     * @param string $html
     * @param int $draftitemid Draft item id, of the current user.
     */
    public static function remove_unused_files($html, $draftitemid) {
        global $USER;
        $usercontextid = \context_user::instance($USER->id)->id;
        $html = html_entity_decode((string) $html, ENT_QUOTES, 'UTF-8');
        // Without slash arguments a draft file URL is draftfile.php?file=/context/user/draft/item/path, encoded.
        $html = preg_replace_callback('~draftfile\.php\?file=([^"\'\s<>&#]+)~i', function ($match) {
            return 'draftfile.php' . rawurldecode($match[1]);
        }, $html);
        $files = get_file_storage()->get_area_files($usercontextid, 'user', 'draft', $draftitemid, 'id', false);
        foreach ($files as $file) {
            if (!self::links($html, $file->get_filepath() . $file->get_filename(), $usercontextid, $draftitemid)) {
                $file->delete();
            }
        }
    }

    /**
     * Whether HTML links a file of a draft area, by @@PLUGINFILE@@ or draft file URL, its path plain or encoded.
     *
     * @param string $html HTML with entities decoded.
     * @param string $path Such as /image.png.
     * @param int $usercontextid
     * @param int $draftitemid
     * @return bool
     */
    private static function links($html, $path, $usercontextid, $draftitemid) {
        $segments = explode('/', $path);
        $paths = [];
        foreach ([null, 'rawurlencode', 'urlencode'] as $encode) {
            $encoded = $encode ? implode('/', array_map($encode, $segments)) : $path;
            $paths[] = preg_quote($encoded, '~');
            $paths[] = preg_quote(preg_replace_callback('~%[0-9A-F]{2}~', function ($hex) {
                return strtolower($hex[0]);
            }, $encoded), '~');
        }
        $prefix = '(?:@@PLUGINFILE@@|draftfile\.php/' . (int) $usercontextid . '/user/draft/' . (int) $draftitemid . ')';
        // The path ends the link: a longer name with the same start is another file.
        return (bool) preg_match('~' . $prefix . '(?:' . implode('|', array_unique($paths)) . ')(?=["\'\s<>?#),;]|$)~', $html);
    }

    /**
     * The options of an editor element of a form.
     *
     * @param \MoodleQuickForm $mform
     * @param string $name Element name.
     * @return array
     */
    public static function element_options($mform, $name) {
        $element = $mform->getElement($name);
        $property = new \ReflectionProperty($element, '_options');
        /* @phpstan-ignore smaller.alwaysFalse (Moodle before 4.4 runs on older PHP) */
        if (PHP_VERSION_ID < 80100) {
            $property->setAccessible(true);
        }
        return $property->getValue($element);
    }

    /**
     * Store one data URI as a draft file.
     *
     * @param string $uri The data URI.
     * @param string $alt Alt text of its tag, or "".
     * @param int $draftitemid
     * @param array $options Editor options.
     * @param string $field
     * @return string The URL of the draft file.
     */
    private static function store($uri, $alt, $draftitemid, array $options, $field) {
        global $USER;
        if (!preg_match('~^data:([^;,]*)((?:;[^;,]*)*),(.*)$~is', $uri, $match)) {
            throw api_exception::field($field, 'not a valid data URI');
        }
        $mimetype = strtolower(trim($match[1])) ?: 'text/plain';
        $parameters = array_map('strtolower', array_map('trim', explode(';', $match[2])));
        if (in_array('base64', $parameters, true)) {
            $content = base64_decode(preg_replace('~\s+~', '', $match[3]), true);
            if ($content === false) {
                throw api_exception::field($field, 'a data URI is not valid base64');
            }
        } else {
            $content = rawurldecode($match[3]);
        }
        $extension = self::extension($mimetype);
        if ($extension === null) {
            throw api_exception::field($field, "a data URI has the type {$mimetype}, which Moodle does not know");
        }

        $fs = get_file_storage();
        $usercontext = \context_user::instance($USER->id);
        $filename = self::filename($alt, $content, $extension);
        $existing = $fs->get_file($usercontext->id, 'user', 'draft', $draftitemid, '/', $filename);
        if ($existing && $existing->get_contenthash() === sha1($content)) {
            return \moodle_url::make_draftfile_url($draftitemid, '/', $filename)->out(false);
        }
        if ($existing) {
            $filename = $fs->get_unused_filename($usercontext->id, 'user', 'draft', $draftitemid, '/', $filename);
        }
        self::check_limits($draftitemid, $options, strlen($content), $filename, $field);
        $fs->create_file_from_string([
            'contextid' => $usercontext->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftitemid,
            'filepath' => '/',
            'filename' => $filename,
            'userid' => $USER->id,
        ], $content);
        return \moodle_url::make_draftfile_url($draftitemid, '/', $filename)->out(false);
    }

    /**
     * Refuse a file the editor would not take: files not allowed, too many, too large.
     *
     * @param int $draftitemid
     * @param array $options Editor options.
     * @param int $size Size of the new file.
     * @param string $filename
     * @param string $field
     */
    private static function check_limits($draftitemid, array $options, $size, $filename, $field) {
        global $CFG, $USER;
        $maxfiles = isset($options['maxfiles']) ? (int) $options['maxfiles'] : 0;
        $returntypes = isset($options['return_types']) ? (int) $options['return_types'] : FILE_INTERNAL;
        if ($maxfiles == 0 || !($returntypes & FILE_INTERNAL)) {
            throw api_exception::field($field, 'files are not allowed in this field');
        }
        if ($maxfiles > 0) {
            $files = get_file_storage()->get_area_files(
                \context_user::instance($USER->id)->id,
                'user',
                'draft',
                $draftitemid,
                'id',
                false
            );
            if (count($files) >= $maxfiles) {
                throw api_exception::field($field, "at most {$maxfiles} files are allowed in this field");
            }
        }
        $maxbytes = get_max_upload_file_size($CFG->maxbytes, isset($options['maxbytes']) ? $options['maxbytes'] : 0);
        if ($maxbytes > 0 && $size > $maxbytes) {
            throw api_exception::field($field, "the file {$filename} is larger than the limit of " . display_size($maxbytes));
        }
        $areamaxbytes = isset($options['areamaxbytes']) ? $options['areamaxbytes'] : FILE_AREA_MAX_BYTES_UNLIMITED;
        if (file_is_draft_area_limit_reached($draftitemid, $areamaxbytes, $size)) {
            throw api_exception::field($field, 'the files are larger than the limit of this field, ' . display_size($areamaxbytes));
        }
    }

    /**
     * The file name: the alt text, or the SHA-1 hash of the content, with the extension.
     *
     * @param string $alt
     * @param string $content
     * @param string $extension
     * @return string
     */
    private static function filename($alt, $content, $extension) {
        $name = trim(clean_param($alt, PARAM_FILE));
        $suffix = '.' . $extension;
        if (\core_text::strtolower(\core_text::substr($name, -\core_text::strlen($suffix))) === $suffix) {
            $name = \core_text::substr($name, 0, -\core_text::strlen($suffix));
        }
        $name = trim(\core_text::substr($name, 0, self::MAX_NAME), ' .');
        return ($name === '' ? sha1($content) : $name) . $suffix;
    }

    /**
     * The file extension of a media type: the one named like the subtype, such as png, or else the first Moodle knows.
     *
     * @param string $mimetype
     * @return string|null Null for a type Moodle does not know.
     */
    private static function extension($mimetype) {
        $extensions = [];
        foreach (\core_filetypes::get_types() as $extension => $info) {
            if ($info['type'] === $mimetype) {
                $extensions[] = (string) $extension;
            }
        }
        if (!$extensions) {
            return null;
        }
        $subtype = substr($mimetype, strpos($mimetype, '/') + 1);
        return in_array($subtype, $extensions, true) ? $subtype : $extensions[0];
    }
}
