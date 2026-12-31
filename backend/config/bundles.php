<?php
// API auth is explicitly enforced by AuthService in protected controllers.
// Register SecurityBundle only when Symfony firewalls/authenticators are configured and tested.
return [Symfony\Bundle\FrameworkBundle\FrameworkBundle::class => ['all'=>true]];
