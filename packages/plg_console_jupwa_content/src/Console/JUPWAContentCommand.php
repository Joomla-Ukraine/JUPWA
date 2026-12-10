<?php
/**
 * @package     JU.Plugin
 * @subpackage  Console.JUPWAContent
 *
 * @copyright   Copyright (C) 2025 Denes Nosov.
 * @license     GNU General Public License version 3 or later.
 */

namespace JU\Plugin\Console\JUPWAContent\Console;

use GuzzleHttp\Exception\GuzzleException;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\Component\Content\Site\Helper\RouteHelper;
use Joomla\Console\Command\AbstractCommand;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\DatabaseInterface;
use JUPWA\Console\Console;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

\defined('_JEXEC') or die;

/**
 * @since  2.0
 */
class JUPWAContentCommand extends AbstractCommand
{
    use DatabaseAwareTrait;

    private Language $lang;

    /**
     * The default command name
     *
     * @since  2.0
     * @var    string
     *
     */
    protected static $defaultName = 'jupwa_content:run';

    /**
     * @since 2.0
     * @var InputInterface
     */
    private InputInterface $cliInput;

    /**
     * SymfonyStyle Object
     * @since 2.0
     * @var SymfonyStyle
     */
    private SymfonyStyle $ioStyle;

    /**
     * @since 2.0
     */
    protected $params;

    /**
     * @since 2.0
     */
    protected function getParams()
    {
        return $this->params;
    }

    /**
     * @param $params
     *
     * @since 2.0
     */
    public function setParams($params): void
    {
        $this->params = $params;
    }

    /**
     * @throws \Exception
     */
    public function __construct(?string $name = null)
    {
        parent::__construct($name);

        $this->setDatabase(Factory::getContainer()->get(DatabaseInterface::class));
        $this->lang = Factory::getApplication()->getLanguage();
    }

    /**
     * Initialise the command.
     *
     * @return  void
     *
     * @throws \Exception
     * @since   2.0
     */
    protected function configure(): void
    {
        $lang = Factory::getApplication()->getLanguage();
        $lang->load('plg_console_jupwa_content', JPATH_BASE.'/plugins/console/jupwa_content');

        $this->addArgument('action', InputArgument::REQUIRED, 'name of action');
        $this->addOption('live_site', "s", InputOption::VALUE_OPTIONAL, "live_site");
        $this->addOption('catid', "c", InputOption::VALUE_OPTIONAL, "catid");
        $this->addOption('featured', "f", InputOption::VALUE_OPTIONAL, "featured");

        $this->setDescription(Text::_('PLG_CONSOLE_JUPWA_CONTENT_DESCRIPTION'));
    }

    /**
     * Internal function to execute the command.
     *
     * @param InputInterface $input The input to inject into the command.
     * @param OutputInterface $output The output to inject into the command.
     *
     * @return  integer  The command exit code
     *
     * @throws \Exception
     * @since   2.0
     */
    protected function doExecute(InputInterface $input, OutputInterface $output): int
    {
        $this->configureIO($input, $output);
        $action = $this->cliInput->getArgument('action');

        if (!in_array($action, ['last', 'random'], true)) {
            $this->ioStyle->error("Unknown action: $action");

            return 2;
        }

        $adminApp = Factory::getContainer()->get(SiteApplication::class);
        Factory::$application = $adminApp;

        $params = $this->getParams();
        $options = [
            'action' => $action,
            'live_site' => Console::command($params, $input, 'live_site'),
            'catid' => Console::command($params, $input, 'catid'),
            'featured' => Console::command($params, $input, 'featured'),
        ];

        if (!$this->content($options)) {
            $this->ioStyle->error('The notification could not be recorded.');

            return 1;
        }

        $output->writeln('<info>successfully</info>');

        return 0;
    }

    /**
     *
     * @param array $options
     *
     * @return bool
     * @throws GuzzleException
     * @since 2.0
     */
    private function content(array $options = []): bool
    {
        $live_site = $options["live_site"];

        $items = $this->sql_query($options);
        foreach ($items as $item) {
            $slug = $item->id.($item->alias ? ':'.$item->alias : '');
            $language = (Multilanguage::isEnabled() ? $item->language : '');
            $link = Route::_(RouteHelper::getArticleRoute($slug, $item->catid, $language));
            $link = str_replace(JPATH_CLI, '', $link);
            $link = str_replace('set/by/console/application/', '', $link);
            $link = $live_site.$link;

            $check = Console::check([
                'status' => 1,
                'object_group' => 'com_content',
                'object_id' => $item->id,
                'order_url' => $link,
            ]);

            if ($check == 0) {
                $result = [
                    'user' => 0,
                    'id' => $item->id,
                    'title' => $item->category,
                    'desc' => $item->title,
                    'link' => $link,
                ];

                if (!Console::send($result)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     *
     * @param $options
     *
     * @return array
     * @since 2.0
     */
    private function sql_query($options): array
    {
        $action = $options["action"];
        $catid = $options["catid"];
        $featured = $options["featured"];

        $db = $this->getDatabase();
        $query = $db->createQuery();

        $query->select([
            'a.id',
            'a.catid',
            'a.state',
            'a.alias',
            'a.title',
            'cc.title AS category',
        ]);
        $query->where($db->quoteName('a.state').' = '.$db->Quote('1'));

        $cat_arr = [];
        if ($catid) {
            $cat_arr[] = $catid;
        }

        if (is_array($catid)) {
            $cat_arr = [];
            foreach ($catid as $key => $curr) {
                if ((int)$curr) {
                    $cat_arr[$key] = (int)$curr;
                }
            }
        }

        if (Multilanguage::isEnabled()) {
            $query->select(['a.language']);
            $query->where(
                $db->quoteName('a.language').' IN ('.$db->Quote($this->lang->getTag()).','.$db->quote(
                    '*'
                ).')'
            );
        }

        if ($featured == 1) {
            $query->select(['a.featured']);
        }

        $query->from('#__content AS a');

        if (is_array($cat_arr) && count($cat_arr)) {
            $query->where($db->quoteName('a.catid').' IN ('.implode(',', $cat_arr).')');
        }

        $query->join('LEFT', '#__categories AS cc ON cc.id = a.catid');

        $query->where($db->quoteName('a.featured').' = '.$db->Quote($featured));

        $ordering = 'a.created DESC';
        if ($action === 'random') {
            $ordering = 'rand()';
        }

        $query->order($ordering);
        $query->setLimit(1);
        $db->setQuery($query);

        return $db->loadObjectList();
    }

    /**
     * Configures the IO
     *
     * @param InputInterface $input Console Input
     * @param OutputInterface $output Console Output
     *
     * @return void
     *
     * @since 2.0
     *
     */
    private function configureIO(InputInterface $input, OutputInterface $output): void
    {
        $this->cliInput = $input;
        $this->ioStyle = new SymfonyStyle($input, $output);
    }
}
