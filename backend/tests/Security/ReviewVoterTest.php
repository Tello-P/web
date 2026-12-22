<?php

namespace App\Tests\Security;

use App\Entity\Review;
use App\Entity\User;
use App\Security\Voter\ReviewVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class ReviewVoterTest extends TestCase
{
    private function makeUser(string $email, string $username, string $role = 'ROLE_USER'): User
    {
        $user = new User();
        $user->setEmail($email)->setUsername($username)->setRoles([$role]);

        return $user;
    }

    private function makeReview(User $owner): Review
    {
        $review = new Review();
        $review->setUser($owner);

        return $review;
    }

    public function testOwnerCanEditAndDeleteOwnReview(): void
    {
        $owner = $this->makeUser('owner@uni.example', 'owner');
        $review = $this->makeReview($owner);
        $voter = new ReviewVoter();
        $token = new UsernamePasswordToken($owner, 'main', $owner->getRoles());

        self::assertSame(ReviewVoter::ACCESS_GRANTED, $voter->vote($token, $review, [ReviewVoter::EDIT]));
        self::assertSame(ReviewVoter::ACCESS_GRANTED, $voter->vote($token, $review, [ReviewVoter::DELETE]));
    }

    public function testNonOwnerCannotEditOrDeleteOthersReview(): void
    {
        $owner = $this->makeUser('owner@uni.example', 'owner');
        $other = $this->makeUser('other@uni.example', 'other');
        $review = $this->makeReview($owner);
        $voter = new ReviewVoter();
        $token = new UsernamePasswordToken($other, 'main', $other->getRoles());

        self::assertSame(ReviewVoter::ACCESS_DENIED, $voter->vote($token, $review, [ReviewVoter::EDIT]));
        self::assertSame(ReviewVoter::ACCESS_DENIED, $voter->vote($token, $review, [ReviewVoter::DELETE]));
    }

    public function testAdminCanDeleteButNotRewriteSomeoneElsesReview(): void
    {
        $owner = $this->makeUser('owner@uni.example', 'owner');
        $admin = $this->makeUser('admin@uni.example', 'admin', 'ROLE_ADMIN');
        $review = $this->makeReview($owner);
        $voter = new ReviewVoter();
        $token = new UsernamePasswordToken($admin, 'main', $admin->getRoles());

        self::assertSame(ReviewVoter::ACCESS_DENIED, $voter->vote($token, $review, [ReviewVoter::EDIT]));
        self::assertSame(ReviewVoter::ACCESS_GRANTED, $voter->vote($token, $review, [ReviewVoter::DELETE]));
    }
}
