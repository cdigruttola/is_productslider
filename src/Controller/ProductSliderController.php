<?php

declare(strict_types=1);

namespace Oksydan\IsProductSlider\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Oksydan\IsProductSlider\Entity\ProductSlider;
use Oksydan\IsProductSlider\Filter\ProductSliderFilters;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Form\Handler;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\Builder\FormBuilderInterface;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\Handler\FormHandler;
use PrestaShop\PrestaShop\Core\Grid\GridFactory;
use PrestaShop\PrestaShop\Core\Grid\Position\Exception\PositionDataException;
use PrestaShop\PrestaShop\Core\Grid\Position\Exception\PositionUpdateException;
use PrestaShop\PrestaShop\Core\Grid\Position\GridPositionUpdater;
use PrestaShop\PrestaShop\Core\Grid\Position\PositionDefinition;
use PrestaShop\PrestaShop\Core\Grid\Position\PositionUpdateFactory;
use PrestaShopBundle\Controller\Admin\PrestaShopAdminController;
use PrestaShopBundle\Entity\Shop;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class ProductSliderController extends PrestaShopAdminController
{

    public function index(
        ProductSliderFilters $filters,
        #[Autowire(service: 'oksydan.is_productslider.grid.product_slider_grid_factory')]
        GridFactory $sliderGridFactory,
        #[Autowire(service: 'oksydan.is_productslider.product_slider_configuration.form_handler')]
        Handler $configurationFormHandler,
    ): Response {
        $sliderGrid = $sliderGridFactory->getGrid($filters);

        $configurationForm = $configurationFormHandler->getForm();

        return $this->render('@Modules/is_productslider/views/templates/admin/index.html.twig', [
            'translationDomain' => 'Modules.Isproductslider.Admin',
            'sliderGrid' => $this->presentGrid($sliderGrid),
            'configurationForm' => $configurationForm->createView(),
            'help_link' => false,
        ]);
    }

    public function create(
        Request $request,
        #[Autowire(service: 'oksydan.is_productslider.form.identifiable_object.builder.product_slider_form_builder')]
        FormBuilderInterface $formDataHandler,
        #[Autowire(service: 'oksydan.is_productslider.form.identifiable_object.handler.product_slider_form_handler')]
        FormHandler $formHandler,
    ): Response {
        $form = $formDataHandler->getForm();
        $form->handleRequest($request);

        try {
            $result = $formHandler->handle($form);

            if (null !== $result->getIdentifiableObjectId()) {
                $this->addFlash(
                    'success',
                    $this->trans('Successful creation.', [], 'Admin.Notifications.Success')
                );

                return $this->redirectToRoute('productslider_controller');
            }
        } catch (Exception $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages($e)));
        }

        return $this->render('@Modules/is_productslider/views/templates/admin/form.html.twig', [
            'sliderForm' => $form->createView(),
            'title' => $this->trans('Slider', [], 'Modules.Isproductslider.Admin'),
            'help_link' => false,
        ]);
    }

    public function edit(
        Request $request,
        int $sliderId,
        #[Autowire(service: 'oksydan.is_productslider.form.identifiable_object.builder.product_slider_form_builder')]
        FormBuilderInterface $formBuilder,
        #[Autowire(service: 'oksydan.is_productslider.form.identifiable_object.handler.product_slider_form_handler')]
        FormHandler $formHandler,
    ): Response {
        $form = $formBuilder->getFormFor((int) $sliderId);
        $form->handleRequest($request);

        try {
            $result = $formHandler->handleFor($sliderId, $form);

            if (null !== $result->getIdentifiableObjectId()) {
                $this->addFlash(
                    'success',
                    $this->trans('Successful edition.', [], 'Admin.Notifications.Success')
                );

                return $this->redirectToRoute('productslider_controller');
            }
        } catch (Exception $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages($e)));
        }

        return $this->render('@Modules/is_productslider/views/templates/admin/form.html.twig', [
            'sliderForm' => $form->createView(),
            'title' => $this->trans('Slider edit', [], 'Modules.Isproductslider.Admin'),
            'help_link' => false,
        ]);
    }

    public function delete(Request $request, int $sliderId): Response
    {
        $entityManager = $this->container->get(EntityManagerInterface::class);
        $slider = $entityManager
            ->getRepository(ProductSlider::class)
            ->find($sliderId);

        if (!empty($slider)) {
            /** @var ShopContext $multistoreContext */
            $multistoreContext = $this->container->get(ShopContext::class);

            if ($multistoreContext->isAllShopContext()) {
                $slider->clearShops();

                $entityManager->remove($slider);
            } else {
                $shopList = $entityManager
                    ->getRepository(Shop::class)
                    ->findBy(['id' => \Shop::getContextListShopID()]);

                foreach ($shopList as $shop) {
                    $slider->removeShop($shop);
                    $entityManager->flush();
                }

                if (count($slider->getShops()) === 0) {
                    $entityManager->remove($slider);
                }
            }

            $entityManager->flush();
            $this->addFlash(
                'success',
                $this->trans('Successful deletion.', [], 'Admin.Notifications.Success')
            );

            return $this->redirectToRoute('productslider_controller');
        }

        $this->addFlash(
            'error',
            $this->trans('Cannot find slider %d', ['%d' => $sliderId], 'Modules.Isproductslider.Admin')
        );

        return $this->redirectToRoute('productslider_controller');
    }

    /**
     * @param Request $request
     *
     * @return Response
     */
    public function saveConfiguration(
        Request $request,
        #[Autowire(service: 'oksydan.is_productslider.product_slider_configuration.form_handler')]
        Handler $configurationFormHandler,
    ): Response {
        $redirectResponse = $this->redirectToRoute('productslider_controller');

        $form = $configurationFormHandler->getForm();
        $form->handleRequest($request);

        if (!$form->isSubmitted()) {
            return $redirectResponse;
        }

        if ($form->isValid()) {
            $data = $form->getData();
            $saveErrors = $configurationFormHandler->save($data);

            if (0 === count($saveErrors)) {
                $this->addFlash('success', $this->trans('Successful update.', [], 'Admin.Notifications.Success'));

                return $redirectResponse;
            }
        }

        $formErrors = [];

        foreach ($form->getErrors(true) as $error) {
            $formErrors[] = $error->getMessage();
        }

        $this->addFlashErrors($formErrors);

        return $redirectResponse;
    }

    /**
     * @param Request $request
     * @param int $sliderId
     *
     * @return Response
     */
    public function toggleStatus(Request $request, int $sliderId): Response
    {
        $entityManager = $this->container->get(EntityManagerInterface::class);
        $slider = $entityManager
            ->getRepository(ProductSlider::class)
            ->findOneBy(['id' => $sliderId]);

        if (empty($slider)) {
            $response = [
                'status' => false,
                'message' => sprintf('Entity %d doesn\'t exist', $sliderId),
            ];
            $errors = [$response];
            $this->addFlashErrors($errors);

            return $this->redirectToRoute('productslider_controller');
        }

        try {
            $slider->setActive(!$slider->getActive());
            $entityManager->flush();

            $this->addFlash('success', $this->trans('The status has been successfully updated.', [], 'Admin.Notifications.Success'));
        } catch (\Exception $e) {
            $response = [
                'status' => false,
                'message' => sprintf(
                    'There was an error while updating the status of slide %d: %s',
                    $sliderId,
                    $e->getMessage()
                ),
            ];
            $errors = [$response];
            $this->addFlashErrors($errors);
        }

        return $this->redirectToRoute('productslider_controller');
    }

    public function updatePositionAction(
        Request $request,
        #[Autowire(service: 'oksydan.is_productslider.grid.position_definition')]
        PositionDefinition $positionDefinition,
    ): Response
    {
        try {
            $positionsData = [
                'positions' => $request->request->get('positions'),
            ];

            $positionUpdateFactory = $this->container->get(PositionUpdateFactory::class);
            $positionUpdate = $positionUpdateFactory->buildPositionUpdate($positionsData, $positionDefinition);

            $updater = $this->container->get(GridPositionUpdater::class);

            $updater->update($positionUpdate);

            $this->addFlash('success', $this->trans('Successful update.', [], 'Admin.Notifications.Success'));
        } catch (PositionDataException|PositionUpdateException $e) {
            $errors = [$e->toArray()];
            $this->addFlashErrors($errors);
        }

        return $this->redirectToRoute('productslider_controller');
    }

    /**
     * Provides translated error messages for exceptions
     *
     * @return array
     */
    private function getErrorMessages(Exception $e): array
    {
        return [
            Exception::class => [
                $this->trans(
                    'Generic Exception',
                    [],
                    'Modules.Isproductslider.Exceptions'
                ),
            ],
        ];
    }

    public static function getSubscribedServices(): array
    {
        return parent::getSubscribedServices() + [
                EntityManagerInterface::class => EntityManagerInterface::class,
                PositionUpdateFactory::class => PositionUpdateFactory::class,
                GridPositionUpdater::class => GridPositionUpdater::class,
            ];
    }
}
