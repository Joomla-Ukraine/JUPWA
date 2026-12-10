<?php
/**
 * JUPWAPush plugin
 *
 * @version       1.x
 * @package       JUPWA
 * @author        Denys D. Nosov (denys@joomla-ua.org)
 * @copyright (C) 2025-2026 by Denys D. Nosov (https://joomla-ua.org)
 * @license       GNU General Public License version 2 or later; see LICENSE.md
 *
 **/

namespace JU\Plugin\Ajax\JUPWAPush\Extension;

use DeviceDetector\ClientHints;
use DeviceDetector\DeviceDetector;
use Exception;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Event\SubscriberInterface;
use stdClass;

defined('_JEXEC') or die;

class Push extends CMSPlugin implements SubscriberInterface
{
    /**
     * @since  1.0.0
     * @var    boolean
     */
    protected $autoloadLanguage = true;

    /**
     * @return array
     *
     * @since 1.0.0
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onAjaxJUPWAPushCheck' => 'onAjaxJUPWAPushCheck',
            'onAjaxJUPWAPushSubscribe' => 'onAjaxJUPWAPushSubscribe',
            'onAjaxJUPWAPushUnsubscribe' => 'onAjaxJUPWAPushUnsubscribe',
        ];
    }

    /**
     * @param \Joomla\CMS\Event\Plugin\AjaxEvent $event
     *
     * @return void
     *
     * @throws Exception
     * @since 1.0.0
     */
    public function onAjaxJUPWAPushCheck(AjaxEvent $event): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $app = Factory::getApplication();

            $this->auth($app, $event);

            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $user = $app->getIdentity();
            $post = (object)$app->input->post->getArray();
            $fcm_token = $post->fcm_token;

            $query = $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__jupwa_push_users'))
                ->where($db->quoteName('user_id').' = :user_id')
                ->where($db->quoteName('fcm_token').' = :fcm_token')
                ->bind(':user_id', $user->id, ParameterType::INTEGER)
                ->bind(':fcm_token', $fcm_token);

            $db->setQuery($query);
            $db->execute();
            $check = $db->getNumRows();

            $event->updateEventResult($check);

        } else {
            $this->returnError($event, Text::_('PLG_AJAX_JUPWAPUSH_ERROR'), 400);
        }
    }

    /**
     * @param \Joomla\CMS\Event\Plugin\AjaxEvent $event
     *
     * @return void
     *
     * @throws Exception
     * @since 1.0.0
     */
    public function onAjaxJUPWAPushSubscribe(AjaxEvent $event): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $app = Factory::getApplication();

            $this->auth($app, $event);

            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $user = $app->getIdentity();
            $post = (object)$app->input->post->getArray();
            $fcm_token = $post->fcm_token;
            $chek = $this->checkUser($fcm_token);

            if ($chek == 0) {
                $sendResult = \JUPWA\Push\Push::send(
                    $fcm_token,
                    Text::_('PLG_AJAX_JUPWAPUSH_SUBSCRIBE'),
                    'Тепер ви отримуватимете сповіщення!'
                );

                if (($sendResult['success'] ?? false) !== true) {
                    $this->returnError($event, Text::_('PLG_AJAX_JUPWAPUSH_SEND_FAILED'), 502);
                }

                $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
                $clientHints = ClientHints::factory($_SERVER);
                $dd = new DeviceDetector(
                    $userAgent,
                    $clientHints
                );
                $dd->parse();

                $obj = new stdClass();

                if ($user->guest == 0) {
                    $obj->user_id = $user->id;
                }

                $obj->fcm_token = $fcm_token;
                $obj->os = $dd->getOs('name') ?? null;
                $obj->device = $dd->getDeviceName() ?? null;
                $obj->brand = $dd->getBrandName() ?? null;
                $obj->model = $dd->getModel() ?? null;
                $obj->browser = $dd->getClient('name') ?? null;

                $db->insertObject('#__jupwa_push_users', $obj);

                $event->updateEventResult(Text::_('PLG_AJAX_JUPWAPUSH_SUBSCRIBE'));
            } else {
                $event->updateEventResult(Text::_('PLG_AJAX_JUPWAPUSH_SUBSCRIBED'));
            }
        } else {
            $this->returnError($event, Text::_('PLG_AJAX_JUPWAPUSH_ERROR'), 400);
        }
    }

    /**
     * @param \Joomla\CMS\Event\Plugin\AjaxEvent $event
     *
     * @return void
     *
     * @throws Exception
     * @since 1.0.0
     */
    public function onAjaxJUPWAPushUnsubscribe(AjaxEvent $event): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $app = Factory::getApplication();

            $this->auth($app, $event);

            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $user = $app->getIdentity();
            $post = (object)$app->input->post->getArray();
            $fcmToken = $post->fcm_token ?? null;

            if (!is_string($fcmToken) || trim($fcmToken) === '') {
                $this->returnError($event, Text::_('PLG_AJAX_JUPWAPUSH_ERROR'), 400);
            }

            $userId = $user->guest ? 0 : (int) $user->id;

            $query = $db->getQuery(true)
                ->delete($db->quoteName('#__jupwa_push_users'))
                ->where($db->quoteName('user_id').' = :user_id')
                ->where($db->quoteName('fcm_token').' = :fcm_token')
                ->bind(':user_id', $userId, ParameterType::INTEGER)
                ->bind(':fcm_token', $fcmToken);

            $db->setQuery($query);
            $db->execute();

            if ((int) $db->getAffectedRows() === 0) {
                $this->returnError($event, Text::_('PLG_AJAX_JUPWAPUSH_NOT_UNSUBSCRIBED'), 200);
            }

            $event->updateEventResult(Text::_('PLG_AJAX_JUPWAPUSH_UNSUBSCRIBED'));
        } else {
            $this->returnError($event, Text::_('PLG_AJAX_JUPWAPUSH_ERROR'), 400);
        }
    }

    /**
     * @param string $fcmToken
     *
     * @return int
     *
     * @since 1.0
     */
    protected function checkUser(string $fcmToken): int
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__jupwa_push_users'))
            ->where($db->quoteName('fcm_token').' = :fcm_token')
            ->bind(':fcm_token', $fcmToken);

        $db->setQuery($query);
        $db->execute();

        return $db->getNumRows();
    }

    /**
     * @param $app
     * @param $event
     *
     * @return void
     *
     * @throws Exception
     * @since 1.0.0
     */
    protected function auth(
        $app,
        $event
    ): void {
        Session::checkToken() or $this->returnError($event, Text::_('JINVALID_TOKEN'), 403);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->returnError($event, Text::_('PLG_AJAX_JUPWAPUSH_ERROR'), 400);
        }
    }

    /**
     * @param \Joomla\CMS\Event\Plugin\AjaxEvent $event
     * @param                        $message
     * @param int $code
     *
     *
     * @throws Exception
     * @since 1.0.0
     */
    protected function returnError(
        AjaxEvent $event,
        $message,
        int $code = 500
    ): void {
        Factory::getApplication()->enqueueMessage($message, 'error');

        $event->updateEventResult([
            'success' => false,
            'message' => $message,
            'data' => null,
        ]);

        throw new Exception($message, $code);
    }
}