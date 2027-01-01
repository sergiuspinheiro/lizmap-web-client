<?php

/**
 * Page to check that a location plan was made by this site and was not changed.
 *
 * @author    3liz
 * @copyright 2027 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

use Lizmap\Ai\RequestCounter;
use Lizmap\App\ModulesConfig;
use Lizmap\App\SameOrigin;
use Lizmap\App\SitePage;
use Lizmap\LocationPlan\PlanStore;

class locationplanCtrl extends jController
{
    /** Maximum number of checks from an address by hour */
    protected const MAX_BY_HOUR = 60;

    /** Maximum number of checks by day */
    protected const MAX_BY_DAY = 5000;

    /**
     * Check a document, by its file or by its number.
     *
     * The file is not kept: only its fingerprint is compared with the register.
     * Who receives a document can check it: the page is open to everybody, and
     * does not tell who asked for the document nor its place.
     *
     * Parameters: number, and with POST: file.
     *
     * @return jResponseHtml|jResponseRedirect
     */
    public function verify()
    {
        if (!(new ModulesConfig())->isEnabled('locationPlan')) {
            jMessage::add(jLocale::get('view~default.repository.access.denied'), 'error');

            /** @var jResponseRedirect $redirect */
            $redirect = $this->getResponse('redirect');
            $redirect->action = 'view~default:index';

            return $redirect;
        }
        $number = $this->param('number');
        $number = is_string($number) ? mb_substr(trim($number), 0, 20) : '';
        $message = '';
        $status = '';
        if ($this->request->isPostMethod() && !SameOrigin::isCrossSiteRequest($this->request)) {
            if (RequestCounter::countVisitor('planverifycounters', self::MAX_BY_HOUR, self::MAX_BY_DAY) !== null) {
                list($status, $message) = array('danger', jLocale::get('view~locationplan.verify.limit'));
            } else {
                list($status, $message) = $this->check($number);
            }
        }

        /** @var myHtmlResponse $rep */
        $rep = $this->getResponse('html');
        SitePage::prepare($rep, jLocale::get('view~locationplan.verify.title'), jLocale::get('view~locationplan.verify.title'), array('siteinfo', 'alert'));
        $tpl = new jTpl();
        $tpl->assign('number', $number);
        $tpl->assign('status', $status);
        $tpl->assign('message', $message);
        $rep->body->assign('MAIN', $tpl->fetch('view~locationplan_verify'));

        return $rep;
    }

    /**
     * @param string $number
     *
     * @return array{string, string} the kind of the message (Bootstrap) and the message
     */
    protected function check($number): array
    {
        $store = PlanStore::ofSite();
        $file = $_FILES['file'] ?? null;
        $error = is_array($file) && is_int($file['error'] ?? null) ? $file['error'] : UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_OK && is_uploaded_file($file['tmp_name'])) {
            $entry = $store->find('sha256', (string) hash_file('sha256', $file['tmp_name']));
            if (!$entry) {
                return array('danger', jLocale::get('view~locationplan.verify.file.unknown'));
            }
            if ($number !== '' && $number !== $entry['number']) {
                return array('warning', jLocale::get('view~locationplan.verify.file.other', $this->values($entry)));
            }

            return array('success', jLocale::get('view~locationplan.verify.file.ok', $this->values($entry)));
        }
        if ($error !== UPLOAD_ERR_NO_FILE) {
            return array('danger', jLocale::get('view~locationplan.verify.file.error'));
        }
        if ($number === '') {
            return array('danger', jLocale::get('view~locationplan.verify.empty'));
        }
        $entry = $store->find('number', $number);

        return $entry
            ? array('info', jLocale::get('view~locationplan.verify.number.ok', $this->values($entry)))
            : array('danger', jLocale::get('view~locationplan.verify.number.unknown', array($number)));
    }

    /**
     * @param array<string, string> $entry a line of the register
     *
     * @return string[] the number and the date
     */
    protected function values(array $entry): array
    {
        $time = strtotime($entry['date'] ?? '');

        return array($entry['number'], $time ? date(jLocale::get('view~locationplan.date.format'), $time) : '?');
    }
}
