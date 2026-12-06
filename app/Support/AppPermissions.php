<?php

namespace App\Support;

final class AppPermissions
{
    public const ROUTE_VIEW = 'route.view';

    public const ROUTE_CREATE = 'route.create';

    public const ROUTE_UPDATE = 'route.update';

    public const ROUTE_DELETE = 'route.delete';

    public const ROUTE_COMMENT = 'route.comment';

    public const ROUTE_COMMENT_UPDATE = 'route.comment.update';

    public const ROUTE_COMMENT_DELETE = 'route.comment.delete';

    public const ROUTE_RATE = 'route.rate';

    public const GROUP_RIDE_VIEW = 'group_ride.view';

    public const GROUP_RIDE_CREATE = 'group_ride.create';

    public const GROUP_RIDE_UPDATE = 'group_ride.update';

    public const GROUP_RIDE_DELETE = 'group_ride.delete';

    public const GROUP_RIDE_JOIN = 'group_ride.join';

    public const GROUP_RIDE_COMMENT = 'group_ride.comment';

    public const GROUP_RIDE_COMMENT_UPDATE = 'group_ride.comment.update';

    public const GROUP_RIDE_COMMENT_DELETE = 'group_ride.comment.delete';

    public const GROUP_RIDE_INVITE = 'group_ride.invite';

    public const GROUP_VIEW = 'group.view';

    public const GROUP_UPDATE = 'group.update';

    public const GROUP_DELETE = 'group.delete';

    public const GROUP_MEMBERS_MANAGE = 'group.members.manage';

    public const GROUP_ROLES_MANAGE = 'group.roles.manage';

    public const GROUP_INVITATIONS_MANAGE = 'group.invitations.manage';

    public const GROUP_SETTINGS_UPDATE = 'group.settings.update';

    public const GROUP_MATRIX_UPDATE = 'group.matrix.update';

    public const GROUP_DISCORD_UPDATE = 'group.discord.update';

    public const GROUP_LOGO_UPDATE = 'group.logo.update';

    public const ALLOW_ROUTE_COMMENTS = 'allow_route_comments';

    public const ALLOW_RIDE_COMMENTS = 'allow_ride_comments';

    public const ALLOW_ROUTE_RATINGS = 'allow_route_ratings';

    public const ALLOW_GROUP_RIDE_CREATION = 'allow_group_ride_creation';

    public const ALLOW_GROUP_ROUTE_CREATION = 'allow_group_route_creation';
}
