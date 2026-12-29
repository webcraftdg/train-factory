<?php
/**
 * MenuBuilder.php
 *
 * PHP Version 8.3+
 *
 * @author David Ghyse <david.ghyse@webcraftdg.fr>
 * @version XXX
 * @package App\Menu
 */

namespace App\Menu;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;

class MenuBuilder
{
    public function __construct(
        private readonly Security $security
    ) {}

    public function build(): array
    {
        $items = [];
        if ($this->security->isGranted('IS_AUTHENTICATED')) {
            $items[] = [
                'label' => 'Séances',
                'route' => 'bo_session_index',
                'activePattern' => 'bo_session',
            ];
            $items[] = [
                'label' => 'Blocs',
                'route' => 'bo_block_index',
                'activePattern' => 'bo_bloc',
            ];
            $items[] =  [
                'label' => 'Activités',
                'route' => 'bo_activity_index',
                'activePattern' => 'bo_activity_',
            ];
            $items[] =  [
                'label' => 'Exercices',
                'route' => 'bo_exercise_index',
                'activePattern' => 'bo_exercise_',
            ];
            $items[] =  [
                'label' => 'Organisations',
                'route' => 'bo_organization_index',
                'activePattern' => 'bo_organization_',
            ];
            $items[] =  [
                'label' => 'Plannification',
                'route' => 'bo_session_planning_index',
                'activePattern' => 'bo_session_planning_',
            ];
            $items[] =  [
                'label' => 'Utilisateurs',
                'route' => 'bo_user_index',
                'activePattern' => 'bo_user_',
            ];
            if ($this->security->isGranted(User::ROLE_SUPER_ADMIN)) {
                $items[] = [
                    'label' => 'Notifications',
                    'route' => 'bo_notification_index',
                    'activePattern' => 'bo_notification_',
                ];
            }
        }

        return $items;
    }
}
