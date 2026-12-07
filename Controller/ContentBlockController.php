<?php

declare(strict_types=1);

namespace MauticPlugin\MauticContentBlockBundle\Controller;

use Mautic\CoreBundle\Controller\AbstractStandardFormController;
use MauticPlugin\MauticContentBlockBundle\Entity\ContentBlock;
use MauticPlugin\MauticContentBlockBundle\Model\ContentBlockModel;
use Symfony\Component\Form\Form;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class ContentBlockController extends AbstractStandardFormController
{
    protected function getModelName(): string
    {
        return 'content_block.content_block';
    }

    protected function getRouteBase(): string
    {
        return 'mautic_contentblock';
    }

    protected function getTemplateBase(): string
    {
        return '@MauticContentBlock/ContentBlock';
    }

    protected function getTranslationBase(): string
    {
        return 'mautic.contentblock';
    }

    protected function getDefaultOrderColumn(): string
    {
        return 'name';
    }

    public function indexAction(Request $request, int $page = 1): Response
    {
        return parent::indexStandard($request, $page);
    }

    public function newAction(Request $request): Response
    {
        return parent::newStandard($request);
    }

    public function editAction(Request $request, int $objectId, bool $ignorePost = false): Response
    {
        return parent::editStandard($request, $objectId, $ignorePost);
    }

    public function deleteAction(Request $request, int $objectId): Response
    {
        if ($blocked = $this->refuseIfLinkedAndInUse($objectId)) {
            return $blocked;
        }

        return parent::deleteStandard($request, $objectId);
    }

    public function batchDeleteAction(Request $request): Response
    {
        $decoded = json_decode((string) $request->query->get('ids', ''), true);
        if (!is_array($decoded)) {
            return parent::batchDeleteStandard($request);
        }

        $allowed = [];
        foreach ($decoded as $id) {
            if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
                $allowed[] = $id;
                continue;
            }

            if ($this->refuseIfLinkedAndInUse((int) $id) instanceof Response) {
                continue;
            }

            $allowed[] = (int) $id;
        }

        $request->query->set('ids', (string) json_encode(array_values($allowed)));

        return parent::batchDeleteStandard($request);
    }

    /**
     * A linked block that emails still reference cannot become a copy block. The emails would
     * keep {contentblock=<id>}, and the next send would delete that content.
     */
    protected function beforeEntitySave($entity, Form $form, $action, $objectId = null, $isClone = false): bool
    {
        if ($isClone || 'edit' !== $action || !$entity instanceof ContentBlock || $entity->isLinked()) {
            return true;
        }

        $change = $entity->getChanges()['linked'] ?? null;
        if ([true, false] !== $change) {
            return true;
        }

        $blockId = $entity->getId();
        if (!is_int($blockId)) {
            return true;
        }

        /** @var ContentBlockModel $model */
        $model  = $this->getModel($this->getModelName());
        $emails = $model->getRepository()->findEmailsUsingBlock($blockId);
        if ([] === $emails) {
            return true;
        }

        $names = array_map(static fn (array $email): string => $email['name'].' (#'.$email['id'].')', $emails);
        $form->get('linked')->addError(new FormError($this->translator->trans(
            'mautic.contentblock.linked.keep',
            ['%name%' => $entity->getName(), '%count%' => count($emails), '%emails%' => implode(', ', $names)]
        )));

        return false;
    }

    /**
     * Deleting a copy block is harmless - its MJML already lives in the emails. Deleting a
     * linked block silently empties it out of every email still referencing the token, so
     * refuse and name the emails instead.
     */
    private function refuseIfLinkedAndInUse(int $objectId): ?Response
    {
        /** @var ContentBlockModel $model */
        $model  = $this->getModel('content_block.content_block');
        $entity = $model->getEntity($objectId);

        if (!$entity instanceof ContentBlock) {
            return null;
        }

        $emails = $model->emailsUsingLinkedBlock($entity);
        if ([] === $emails) {
            return null;
        }

        $names = array_map(static fn (array $e): string => $e['name'].' (#'.$e['id'].')', $emails);

        $this->addFlashMessage(
            'mautic.contentblock.delete.in_use',
            ['%name%' => $entity->getName(), '%count%' => count($emails), '%emails%' => implode(', ', $names)],
            'error',
            'messages'
        );

        return $this->redirectToRoute('mautic_contentblock_index');
    }

    /**
     * @param array<string, mixed> $args
     *
     * @return array<string, mixed>
     */
    protected function getViewArguments(array $args, mixed $action): array
    {
        $args['passthroughVars']['mauticContent'] = match ($action) {
            'index' => 'contentBlock',
            default => 'contentBlockEdit',
        };

        // List page: usage for the linked blocks on this page, one query for all of them.
        if ('index' === $action && isset($args['viewParameters']['items'])) {
            $linkedIds = [];
            foreach ($args['viewParameters']['items'] as $item) {
                if ($item instanceof ContentBlock && $item->isLinked()) {
                    $linkedIds[] = (int) $item->getId();
                }
            }

            /** @var ContentBlockModel $model */
            $model = $this->getModel('content_block.content_block');

            $args['viewParameters']['usedInEmails'] = $model->getRepository()->findEmailsUsingBlocks($linkedIds);
        }

        // Only linked blocks leave a trace in the email ({contentblock=<id>}); a copy block's
        // MJML is indistinguishable from hand-built content once dropped, so it has no usage.
        $entity = $args['viewParameters']['entity'] ?? null;
        if ('edit' === $action && $entity instanceof ContentBlock && $entity->getId() && $entity->isLinked()) {
            /** @var ContentBlockModel $model */
            $model = $this->getModel('content_block.content_block');

            $args['viewParameters']['usedInEmails'] = $model->getRepository()->findEmailsUsingBlock((int) $entity->getId());
        }

        return $args;
    }
}
