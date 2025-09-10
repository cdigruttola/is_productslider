<?php

declare(strict_types=1);

namespace Oksydan\IsProductSlider\Form\Provider;

use Doctrine\ORM\EntityRepository;
use Oksydan\IsProductSlider\Entity\ProductSlider;
use PrestaShop\PrestaShop\Adapter\Product\Image\ProductImagePathFactory;
use PrestaShop\PrestaShop\Adapter\Product\Image\Repository\ProductImageRepository;
use PrestaShop\PrestaShop\Adapter\Product\Repository\ProductRepository;
use PrestaShop\PrestaShop\Adapter\Shop\Context;
use PrestaShop\PrestaShop\Core\Domain\Product\QueryResult\RelatedProduct;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductId;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\DataProvider\FormDataProviderInterface;
use PrestaShopBundle\Entity\Lang;
use PrestaShopBundle\Entity\Repository\LangRepository;

class ProductSliderFormDataProvider implements FormDataProviderInterface
{
    /**
     * @var EntityRepository
     */
    private $repository;

    /**
     * @var LangRepository
     */
    private $langRepository;

    /**
     * @var Context
     */
    private $shopContext;
    /**
     * @var string
     */
    private $employeeIsoCode;

    /**
     * @var ProductRepository
     */
    private $productRepository;

    /**
     * @var ProductImageRepository
     */
    private $productImageRepository;

    /**
     * @var ProductImagePathFactory
     */
    private $productImagePathFactory;

    /**
     * ProductSliderFormDataProvider constructor.
     *
     * @param EntityRepository $repository
     */
    public function __construct(
        EntityRepository $repository,
        LangRepository $langRepository,
        Context $shopContext,
        $employeeIsoCode,
        ProductRepository $productRepository,
        ProductImageRepository $productImageRepository,
        ProductImagePathFactory $productImagePathFactory
    ) {
        $this->repository = $repository;
        $this->langRepository = $langRepository;
        $this->shopContext = $shopContext;
        $this->employeeIsoCode = $employeeIsoCode;
        $this->productRepository = $productRepository;
        $this->productImageRepository = $productImageRepository;
        $this->productImagePathFactory = $productImagePathFactory;
    }

    /**
     * @param mixed $id
     *
     * @return array
     */
    public function getData($id): array
    {
        /** @var ProductSlider $slider */
        $slider = $this->repository->findOneBy(['id' => (int) $id]);

        /** @var Lang $lang */
        $lang = $this->langRepository->getOneByLocaleOrIsoCode($this->employeeIsoCode);

        $shopIds = [];
        $sliderData = [];

        foreach ($slider->getShops() as $shop) {
            $shopIds[] = $shop->getId();
        }

        $sliderData['shop_association'] = $shopIds;
        $sliderData['active'] = $slider->getActive();
        $sliderData['type_products_show'] = $slider->getTypeProductsShow();

        $relatedProducts = [];
        $productIds = $slider->getProductIds();
        foreach ($productIds as $productId) {
            $product = new \Product($productId);
            $productIdValue = new ProductId((int) $productId);
            // related products are not multishop compatible,
            // so we just use default product shop to retrieve info required by multishop repositories
            $shopId = $this->productRepository->getProductDefaultShopId($productIdValue);
            $imageId = $this->productImageRepository->getDefaultImageId($productIdValue, $shopId);
            $imagePath = $imageId ?
                $this->productImagePathFactory->getPathByType($imageId, ProductImagePathFactory::IMAGE_TYPE_HOME_DEFAULT) :
                $this->productImagePathFactory->getNoImagePath(ProductImagePathFactory::IMAGE_TYPE_HOME_DEFAULT)
            ;

            $relatedProducts[] = new RelatedProduct(
                $productIdValue->getValue(),
                $product->name[$lang->getId()],
                $product->reference,
                $imagePath
            );
        }

        $relatedProductsData = [];
        foreach ($relatedProducts as $relatedProduct) {
            $productName = $relatedProduct->getName();

            if (!empty($relatedProduct->getReference())) {
                $productName .= sprintf(
                    ' (ref: %s)',
                    $relatedProduct->getReference()
                );
            }

            $relatedProductsData[] = [
                'id' => $relatedProduct->getProductId(),
                'name' => $productName,
                'image' => $relatedProduct->getImageUrl(),
            ];
        }

        $sliderData['product_ids'] = $relatedProductsData;
        $sliderData['category_id'] = $slider->getCategoryId();

        foreach ($slider->getProductSliderLangs() as $sliderLang) {
            $sliderData['title'][$sliderLang->getLang()->getId()] = $sliderLang->getTitle();
            $sliderData['subtitle'][$sliderLang->getLang()->getId()] = $sliderLang->getSubtitle();
        }

        return $sliderData;
    }

    /**
     * @return array
     */
    public function getDefaultData(): array
    {
        return [
            'title' => [],
            'subtitle' => [],
            'type_products_show' => 'all',
            'product_ids' => null,
            'category_id' => null,
            'active' => false,
            'shop_association' => $this->shopContext->getContextListShopID(),
        ];
    }
}
