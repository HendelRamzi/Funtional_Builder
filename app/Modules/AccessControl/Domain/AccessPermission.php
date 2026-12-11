<?php

namespace App\Modules\AccessControl\Domain;

/** Capacites explicites controlees par les policies et les actions metier. */
enum AccessPermission: string
{
    case PanelAccess = 'panel.access';
    case ProjectsView = 'projects.view';
    case ProjectsCreate = 'projects.create';
    case ProjectsUpdate = 'projects.update';
    case ProjectsProduction = 'projects.production';
    case DocumentsView = 'documents.view';
    case DocumentsCreate = 'documents.create';
    case DocumentsUpdate = 'documents.update';
    case DocumentsAssign = 'documents.assign';
    case RevisionsView = 'revisions.view';
    case RevisionsCreate = 'revisions.create';
    case RevisionsUpdate = 'revisions.update';
    case PublishDevelopment = 'revisions.publish-development';
    case RequestPublication = 'revisions.request-publication';
    case PublishProduction = 'revisions.publish-production';
    case RequestsView = 'requests.view';
    case RequestsDecide = 'requests.decide';
    case CommentsWrite = 'comments.write';
    case UsersView = 'users.view';
    case UsersCreate = 'users.create';
    case UsersUpdate = 'users.update';
    case RolesManage = 'roles.manage';
    case CatalogueManage = 'catalogue.manage';
    case RubricsReorder = 'rubrics.reorder';
    case WordsManage = 'words.manage';
    case PrototypeAccess = 'prototype.access';

    /** @return array<string, string> Ressources exposees dans le panneau, y compris celles du plugin. */
    public static function resourceLabels(): array
    {
        return [
            'projects' => 'Projets',
            'users' => 'Utilisateurs',
            'documents' => 'Fonctionnels',
            'revisions' => 'Révisions',
            'requests' => 'Requêtes',
            'equipment-types' => 'Types d’équipements',
            'rubrics' => 'Rubriques',
            'roles' => 'Rôles',
            'permissions' => 'Permissions',
            'words' => 'Documents Word',
        ];
    }

    /** @return list<string> Capacites standard, independantes des workflows deja disponibles. */
    public static function resourceActions(): array
    {
        return ['view-any', 'view', 'create', 'update', 'delete', 'delete-any', 'restore', 'restore-any', 'force-delete', 'force-delete-any', 'replicate', 'reorder'];
    }

    /** @return list<string> Matrice des ressources completee par les capacites metier existantes. */
    public static function allNames(): array
    {
        $names = array_map(fn (self $permission): string => $permission->value, self::cases());
        foreach (array_keys(self::resourceLabels()) as $scope) {
            foreach (self::resourceActions() as $action) {
                $names[] = $scope.'.'.$action;
            }
        }

        return array_values(array_unique($names));
    }
}
