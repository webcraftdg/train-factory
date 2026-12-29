<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Unit;

use App\Entity\{Exercise, Organization};
use App\Repository\OrganizationRepository;
use App\Security\Voter\ResourceVoter;
use App\Serializer\ResourceNormalizer;
use App\Service\{ErrorResolver, OrganizationResolver, ParamsQueryResolver};
use App\Service\Api\FormErrorFormatter;
use App\Tests\TrainFactory\Support\Fixtures;
use Doctrine\ORM\{EntityManagerInterface, QueryBuilder};
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\{FormType, TextType};
use Symfony\Component\Form\{FormError, Forms};
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class UtilityTest extends TestCase
{
    public function testErrorResolverPrioritizesForbidden(): void
    {
        self::assertTrue((new ErrorResolver())->isValid());
        self::assertSame(400, (new ErrorResolver(null, [['message' => 'invalid']]))->getStatusCode());
        $result = new ErrorResolver(null, [['code' => 400], ['code' => 403], ['code' => 400]]);
        self::assertFalse($result->isValid());
        self::assertSame(403, $result->getStatusCode());
    }

    public function testOrganizationResolverCreatesOnlyNewOrganization(): void
    {
        $repo = $this->createStub(OrganizationRepository::class);
        $repo->method('findOneBy')->willReturnCallback(fn(array $criteria) => $criteria['name'] === 'Existing' ? new Organization() : null);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('persist')->with(self::isInstanceOf(Organization::class));
        $resolver = new OrganizationResolver($repo, $em);
        self::assertFalse($resolver->resolve('Existing'));
        $org = $resolver->resolve('New');
        self::assertInstanceOf(Organization::class, $org);
        self::assertSame('New', $org->getName());
        self::assertTrue($org->isActive());
    }

    public function testQueryResolverUsesParametersAndOrGroup(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getExpressionBuilder')->willReturn(new \Doctrine\ORM\Query\Expr());
        $qb = (new QueryBuilder($em))->select('e')->from(Exercise::class, 'e');
        $result = (new ParamsQueryResolver())->resolve($qb, 'e', ['like' => ['name' => 'direct', 'description' => 'direct'], 'visibility' => 'private']);
        self::assertSame($qb, $result);
        self::assertStringContainsString('e.name LIKE :name OR e.description LIKE :description', $qb->getDQL());
        self::assertStringContainsString('e.visibility = :visibility', $qb->getDQL());
        self::assertSame('%direct%', $qb->getParameter('name')->getValue());
        self::assertSame('private', $qb->getParameter('visibility')->getValue());
    }

    public function testNestedFormErrorsHaveAngularCompatiblePath(): void
    {
        $factory = Forms::createFormFactory();
        $builder = $factory->createNamedBuilder('root', FormType::class);
        $blocks = $builder->create('blocks', FormType::class);
        $index = $blocks->create('0', FormType::class);
        $index->add('name', TextType::class);
        $blocks->add($index);
        $builder->add($blocks);
        $form = $builder->getForm();
        $form->get('blocks')->get('0')->get('name')->addError(new FormError('Required'));
        $form->addError(new FormError('Root'));
        $errors = (new FormErrorFormatter())->format($form);
        self::assertContains(['path' => 'blocks[0].name', 'message' => 'Required'], $errors);
        self::assertContains(['path' => '', 'message' => 'Root'], $errors);
        self::assertSame([['path' => '', 'message' => 'Root']], (new FormErrorFormatter())->format($form, false));
    }

    public function testResourceNormalizerAddsPermissionAndAuthor(): void
    {
        $exercise = Fixtures::exercise('A', Fixtures::user());
        $normalizer = $this->createMock(NormalizerInterface::class);
        $normalizer->expects(self::once())->method('normalize')->with($exercise, 'json', [])->willReturn(['name' => 'A']);
        $auth = $this->createMock(AuthorizationCheckerInterface::class);
        $auth->expects(self::once())->method('isGranted')->with(ResourceVoter::EDIT, $exercise)->willReturn(false);
        $subject = new ResourceNormalizer($normalizer, $auth);
        self::assertTrue($subject->supportsNormalization($exercise));
        self::assertFalse($subject->supportsNormalization(new Organization()));
        self::assertSame(['name' => 'A', 'canEdit' => false, 'createdBy' => $exercise->getUser()->getFullName()], $subject->normalize($exercise, 'json'));
    }
}
