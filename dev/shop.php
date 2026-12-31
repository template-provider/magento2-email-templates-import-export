<?php

/**
 * Helper of the tests: looks into a shop and prepares it. Run it in the directory of the shop.
 *
 * dump           prints all email templates as JSON
 * reset          deletes all email templates
 * fill           replaces all email templates by those read as JSON from the standard input
 * render <name>  prints the mail that a customer would get, as JSON
 */

declare(strict_types = 1);

use Magento\Email\Model\ResourceModel\Template\CollectionFactory;
use Magento\Email\Model\TemplateFactory;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;

require getcwd() . '/app/bootstrap.php';

$objectManager = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$objectManager->get(State::class)->setAreaCode('adminhtml');
$objectManager->configure($objectManager->get(ConfigLoaderInterface::class)->load('adminhtml'));
$collectionFactory = $objectManager->get(CollectionFactory::class);
$templateFactory = $objectManager->get(TemplateFactory::class);

$reset = static function () use ($collectionFactory): void {
    foreach ($collectionFactory->create() as $template) {
        $template->delete();
    }
};
$result = null;

switch ($argv[1] ?? '') {
    case 'reset':
        $reset();

        break;
    case 'fill':
        $templates = json_decode((string) stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
        $reset();

        foreach ($templates as $data) {
            $templateFactory->create()->setData($data)->save();
        }

        break;
    case 'dump':
        break;
    case 'render':
        $template = $collectionFactory->create()->addFieldToFilter('template_code', $argv[2])->getFirstItem();
        $mail = $templateFactory->create()->setId($template->getId())
            ->setOptions(['area' => 'frontend', 'store' => 1])
            ->setVars(['name' => 'Ada']);
        $result = ['body' => $mail->processTemplate(), 'subject' => $mail->getSubject()];

        break;
    default:
        throw new InvalidArgumentException('Unknown command');
}

if (null === $result) {
    $result = [];

    foreach ($collectionFactory->create() as $template) {
        $data = $template->getData();
        ksort($data);
        $result[] = $data;
    }
}

echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
