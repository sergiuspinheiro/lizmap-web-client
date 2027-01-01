<?php

/**
 * Delete the data of the modules with the account of a user.
 *
 * @author    3liz
 * @copyright 2027 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

use Lizmap\Users\UserData;

class userDataListener extends jEventListener
{
    /**
     * @param jEvent $event
     */
    public function onAuthRemoveUser($event)
    {
        UserData::delete($event->getParam('login'));
    }
}
