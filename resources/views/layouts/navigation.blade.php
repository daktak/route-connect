<nav x-data="{ mobileMenuOpen: false }" class="bg-white dark:bg-gray-800 dark:bg-gray-800 shadow-sm sticky top-0 z-[1100]" aria-label="Main navigation">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16 gap-2">
            <!-- Logo -->
            <div class="flex items-center min-w-0">
                <a href="{{ route('rides.index') }}" class="flex items-center gap-2 text-lg sm:text-xl font-semibold text-gray-900 dark:text-gray-100 min-w-0">
                    <svg class="w-8 h-8 text-primary shrink-0" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z"/>
                    </svg>
                    <span class="truncate">{{ config('app.name') }}</span>
                </a>
            </div>

            <!-- Desktop Navigation -->
            <div class="hidden md:flex md:items-center md:gap-8">
                <a href="{{ route('routes.index') }}" class="text-sm font-medium text-gray-700 dark:text-gray-300 hover:text-primary transition-colors">
                    Routes
                </a>
                @if(config('maps.enabled', true))
                    <a href="{{ route('routes.map') }}" class="text-sm font-medium text-gray-700 dark:text-gray-300 hover:text-primary transition-colors">
                        Map
                    </a>
                @endif
                <a href="{{ route('rides.index') }}" class="text-sm font-medium text-gray-700 dark:text-gray-300 hover:text-primary transition-colors">
                    Group Rides
                </a>

                @auth
                    @if(config('groups.enabled', true))
                        <a href="{{ route('groups.index') }}" class="text-sm font-medium {{ request()->routeIs('groups.*') ? 'text-primary' : 'text-gray-700 dark:text-gray-300 hover:text-primary' }} transition-colors">
                            Groups
                        </a>
                    @endif
                    <a href="{{ route('routes.create') }}" class="text-sm font-medium {{ request()->routeIs('routes.create') ? 'text-primary' : 'text-gray-700 dark:text-gray-300 hover:text-primary' }} transition-colors">
                        Add Route
                    </a>
                    <a href="{{ route('rides.create') }}" class="text-sm font-medium {{ request()->routeIs('rides.create') ? 'text-primary' : 'text-gray-700 dark:text-gray-300 hover:text-primary' }} transition-colors">
                        Create Ride
                    </a>
                @endauth
            </div>

            <!-- Right Side Actions -->
            <div class="flex items-center gap-1 sm:gap-4 shrink-0">
                <div x-data x-show="$store.pwaInstall.available" x-cloak class="hidden sm:flex">
                    <button type="button" @click="$store.pwaInstall.install()" class="inline-flex items-center gap-2 px-3 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 hover:text-primary hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors" aria-label="Install app">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5m0 0l5-5m-5 5V4"/>
                        </svg>
                        <span>Install app</span>
                    </button>
                </div>
                <div x-data x-show="$store.pwaInstall.isInstalled" x-cloak class="hidden md:flex">
                    <button type="button" @click="window.location.reload()" class="p-2 text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:text-gray-100 hover:bg-gray-100 dark:bg-gray-800 rounded-lg transition-colors" aria-label="Refresh">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-9-9c2.52 0 4.93 1 6.74 2.74L21 8"/>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 3v5h-5"/>
                        </svg>
                    </button>
                </div>
                <button type="button" @click="$store.theme.set($store.theme.mode === 'dark' ? 'light' : 'dark')" class="p-2 text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:text-gray-100 hover:bg-gray-100 dark:bg-gray-800 rounded-lg transition-colors" aria-label="Toggle theme">
                    <svg x-show="$store.theme.mode !== 'dark'" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>
                    <svg x-show="$store.theme.mode === 'dark'" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                </button>
                @guest
                    <a href="{{ route('login') }}" class="text-sm font-medium text-gray-700 dark:text-gray-300 hover:text-primary transition-colors hidden sm:block">
                        Log in
                    </a>
                    <a href="{{ route('register') }}" class="bg-primary text-white text-sm font-medium px-4 py-2 rounded-lg hover:bg-primary-hover transition-colors hidden sm:block">
                        Sign Up
                    </a>
                @else
                    <!-- Notification Bell -->
                    <div x-data="notificationBell" class="relative">
                        <button @click="open = !open" @click.outside="open = false" class="relative p-2 text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:text-gray-100 hover:bg-gray-100 dark:bg-gray-800 rounded-lg transition-colors" aria-label="Notifications">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                            </svg>
                            <span x-show="unreadCount > 0" class="absolute -top-1 -right-1 w-5 h-5 bg-red-500 text-white text-xs font-medium rounded-full flex items-center justify-center">
                                <span x-text="unreadCount"></span>
                            </span>
                        </button>

                        <div x-show="open" x-cloak x-transition:enter="transition ease-out duration-100" x-transition:enter-start="transform opacity-0 scale-95" x-transition:enter-end="transform opacity-100 scale-100" x-transition:leave="transition ease-in duration-75" x-transition:leave-start="transform opacity-100 scale-100" x-transition:leave-end="transform opacity-0 scale-95" class="notification-dropdown">
                            <div class="px-4 py-3 border-b border-gray-100 dark:border-gray-700 flex justify-between items-center">
                                <h3 class="font-semibold text-gray-900 dark:text-gray-100">Notifications</h3>
                                <div class="flex items-center gap-3">
                                    <button @click="markAllAsRead" class="text-xs text-primary hover:underline" x-show="unreadCount > 0">Mark all read</button>
                                    <button @click="clearAll" class="text-xs text-gray-500 dark:text-gray-400 hover:text-red-600 dark:hover:text-red-400 hover:underline" x-show="notifications.length > 0">Clear all</button>
                                </div>
                            </div>

                            <template x-for="notification in notifications" :key="notification.id">
                                <div class="notification-item group relative" :class="{ unread: !notification.read_at }">
                                    <a :href="safeUrl(notification.data.url) || '#'"
                                       @click="markAsRead(notification)"
                                       class="block pr-6">
                                        <p class="text-sm text-gray-900 dark:text-gray-100" x-text="notification.data.message"></p>
                                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1" x-text="formatTime(notification.created_at)"></p>
                                    </a>
                                    <button @click.prevent.stop="dismiss(notification)"
                                            class="absolute top-2 right-2 p-1 text-gray-400 hover:text-red-600 transition-opacity opacity-100 sm:opacity-0 sm:group-hover:opacity-100 focus:opacity-100"
                                            aria-label="Dismiss notification">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                        </svg>
                                    </button>
                                </div>
                            </template>

                            <div x-show="notifications.length === 0" class="px-4 py-4 text-center text-gray-500 dark:text-gray-400 text-sm">
                                No notifications yet
                            </div>

                            @if (config('services.discord.invite_url'))
                                <div class="border-t border-gray-100 dark:border-gray-700">
                                    <a href="{{ config('services.discord.invite_url') }}" target="_blank" rel="noopener noreferrer" class="flex items-center gap-2 px-4 py-3 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-900">
                                        <svg class="w-5 h-5 text-indigo-500" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path d="M20.317 4.369a19.79 19.79 0 0 0-4.885-1.515.074.074 0 0 0-.079.037c-.21.375-.444.864-.608 1.25a18.27 18.27 0 0 0-5.487 0 12.64 12.64 0 0 0-.617-1.25.077.077 0 0 0-.079-.037A19.736 19.736 0 0 0 3.677 4.37a.07.07 0 0 0-.032.027C.533 9.046-.32 13.58.099 18.057a.082.082 0 0 0 .031.057 19.9 19.9 0 0 0 5.993 3.03.078.078 0 0 0 .084-.028c.462-.63.874-1.295 1.226-1.994a.076.076 0 0 0-.041-.106 13.107 13.107 0 0 1-1.872-.892.077.077 0 0 1-.008-.128c.126-.094.252-.192.372-.291a.074.074 0 0 1 .077-.01c3.928 1.793 8.18 1.793 12.061 0a.074.074 0 0 1 .078.009c.12.099.246.198.373.292a.077.077 0 0 1-.006.127 12.3 12.3 0 0 1-1.873.891.077.077 0 0 0-.041.107c.36.698.772 1.362 1.225 1.993a.076.076 0 0 0 .084.029 19.839 19.839 0 0 0 6.002-3.03.077.077 0 0 0 .032-.055c.5-5.177-.838-9.674-3.549-13.66a.061.061 0 0 0-.031-.028ZM8.02 15.331c-1.183 0-2.157-1.085-2.157-2.419 0-1.333.955-2.419 2.157-2.419 1.21 0 2.176 1.095 2.157 2.42 0 1.333-.955 2.418-2.157 2.418Zm7.975 0c-1.183 0-2.157-1.085-2.157-2.419 0-1.333.955-2.419 2.157-2.419 1.21 0 2.176 1.095 2.157 2.42 0 1.333-.947 2.418-2.157 2.418Z"/>
                                        </svg>
                                        Join our Discord
                                    </a>
                                </div>
                            @endif

                            @if (config('services.matrix.invite_url'))
                                <div class="border-t border-gray-100 dark:border-gray-700">
                                    <a href="{{ config('services.matrix.invite_url') }}" target="_blank" rel="noopener noreferrer" class="flex items-center gap-2 px-4 py-3 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-900">
                                        <svg class="w-5 h-5 text-gray-900 dark:text-gray-100" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path d="M.632.55v22.9H2.28V24H0V0h2.28v.55zm7.043 7.26v1.157h.033c.309-.443.683-.784 1.117-1.024.433-.245.936-.365 1.5-.365.54 0 1.033.107 1.481.314.448.208.785.582 1.02 1.108.254-.374.6-.706 1.034-.992.434-.287.95-.43 1.546-.43.453 0 .872.056 1.26.167.388.11.716.286.993.525.276.239.49.547.643.93.15.381.223.834.223 1.353v5.64h-2.55v-4.78c0-.301-.02-.581-.06-.84-.04-.26-.114-.481-.22-.67-.106-.19-.258-.34-.456-.45-.198-.11-.45-.167-.755-.167-.31 0-.564.06-.76.18-.198.12-.356.28-.474.48-.118.2-.2.43-.246.69-.046.26-.07.53-.07.81v4.75h-2.55v-4.73c0-.26-.013-.52-.04-.78-.026-.26-.086-.49-.18-.7-.093-.21-.24-.38-.44-.51-.2-.13-.48-.2-.84-.2-.11 0-.244.02-.402.06-.158.04-.31.11-.456.21-.146.1-.266.24-.36.42-.094.18-.14.42-.14.72v5h-2.55V7.81zm14.63 9.62v-1.16h-.03c-.31.45-.69.79-1.12 1.03-.44.24-.94.36-1.5.36-.54 0-1.03-.1-1.48-.31-.45-.21-.79-.58-1.02-1.11-.25.37-.6.71-1.03.99-.44.29-.95.43-1.55.43-.45 0-.87-.06-1.26-.17-.39-.11-.72-.29-.99-.53-.28-.24-.49-.55-.64-.93-.15-.38-.23-.83-.23-1.35V7.81h2.55v4.78c0 .3.02.58.06.84.04.26.11.48.22.67.11.19.26.34.46.45.2.11.45.17.76.17.31 0 .56-.06.76-.18.2-.12.36-.28.47-.48.12-.2.2-.43.25-.69.04-.26.07-.53.07-.81V7.81h2.55v4.73c0 .26.01.52.04.78.03.26.09.49.18.7.09.21.24.38.44.51.2.13.48.2.84.2.11 0 .24-.02.4-.06.16-.04.31-.11.46-.21.15-.1.27-.24.36-.42.09-.18.14-.42.14-.72v-5h2.55v9.62zm1.953 9.07V.55H24V24h-2.28v-.55z"/>
                                        </svg>
                                        Join our Matrix room
                                    </a>
                                </div>
                            @endif
                        </div>
                    </div>

                    <!-- User Menu -->
                    <div x-data="{ open: false }" class="relative">
                        <button @click="open = !open" @click.outside="open = false" class="flex items-center gap-2 p-2 text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:text-gray-100 hover:bg-gray-100 dark:bg-gray-800 rounded-lg transition-colors">
                            <div class="w-8 h-8 rounded-full bg-primary flex items-center justify-center text-white font-medium">
                                {{ strtoupper(Auth::user()->name[0]) }}
                            </div>
                            <span class="hidden sm:block font-medium text-sm">{{ Auth::user()->name }}</span>
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                        </button>

                        <div x-show="open" x-cloak x-transition class="absolute right-0 mt-2 w-48 bg-white dark:bg-gray-800 rounded-lg shadow-lg border border-gray-100 dark:border-gray-700 py-1 z-[1000]">
                            <a href="{{ route('profile.edit') }}" class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-900 block">Profile</a>
                            <a href="{{ route('routes.index') }}" class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-900 block">My Routes</a>
                            <a href="{{ route('rides.index') }}" class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-900 block">My Rides</a>
                            @if(auth()->user()->isAdmin())
                                <hr class="my-1 border-gray-100 dark:border-gray-700">
                                <a href="{{ route('admin.users.index') }}" class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-900 block">Manage Users</a>
                            @endif
                            <hr class="my-1 border-gray-100 dark:border-gray-700">
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="w-full px-4 py-2 text-left text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-900">Log Out</button>
                            </form>
                        </div>
                    </div>
                @endguest

                <!-- Mobile Menu Button -->
                <button @click="mobileMenuOpen = !mobileMenuOpen" class="md:hidden p-2 text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:text-gray-100 hover:bg-gray-100 dark:bg-gray-800 rounded-lg" :aria-expanded="mobileMenuOpen.toString()" aria-label="Toggle menu">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" x-show="!mobileMenuOpen" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" x-show="mobileMenuOpen" x-cloak aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
        </div>

        <!-- Mobile Menu -->
        <div x-show="mobileMenuOpen" x-cloak x-transition class="md:hidden py-4 border-t border-gray-100 dark:border-gray-700">
            <div class="flex flex-col gap-2">
                <button type="button" x-data x-show="$store.pwaInstall.available" x-cloak @click="$store.pwaInstall.install(); mobileMenuOpen = false" class="px-2 py-2 text-left text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-900 rounded flex items-center gap-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5m0 0l5-5m-5 5V4"/>
                    </svg>
                    Install app
                </button>
                <a href="{{ route('routes.index') }}" class="px-2 py-2 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-900 rounded">Routes</a>
                @if(config('maps.enabled', true))
                    <a href="{{ route('routes.map') }}" class="px-2 py-2 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-900 rounded">Map</a>
                @endif
                <a href="{{ route('rides.index') }}" class="px-2 py-2 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-900 rounded">Group Rides</a>
                @auth
                    @if(config('groups.enabled', true))
                        <a href="{{ route('groups.index') }}" class="px-2 py-2 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-900 rounded">
                            Groups
                        </a>
                    @endif
                    <a href="{{ route('routes.create') }}" class="px-2 py-2 rounded {{ request()->routeIs('routes.create') ? 'text-primary font-medium bg-primary/10' : 'text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-900' }}">Add Route</a>
                    <a href="{{ route('rides.create') }}" class="px-2 py-2 rounded {{ request()->routeIs('rides.create') ? 'text-primary font-medium bg-primary/10' : 'text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-900' }}">Create Ride</a>
                    <hr class="my-2 border-gray-100 dark:border-gray-700">
                    <a href="{{ route('profile.edit') }}" class="px-2 py-2 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-900 rounded">Profile</a>
                    <a href="{{ route('routes.index') }}" class="px-2 py-2 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-900 rounded">My Routes</a>
                    <a href="{{ route('rides.index') }}" class="px-2 py-2 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-900 rounded">My Rides</a>
                    @if(auth()->user()->isAdmin())
                        <a href="{{ route('admin.users.index') }}" class="px-2 py-2 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-900 rounded">Manage Users</a>
                    @endif
                    <form method="POST" action="{{ route('logout') }}" class="px-2 py-2">
                        @csrf
                        <button type="submit" class="w-full text-left text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-900 rounded">Log Out</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="px-2 py-2 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-900 rounded">Log in</a>
                    <a href="{{ route('register') }}" class="px-2 py-2 bg-primary text-white text-center rounded font-medium">Sign Up</a>
                @endauth
            </div>
        </div>
    </div>

    <div x-data x-show="$store.pwaInstall.showHelp" x-cloak class="fixed inset-0 z-[1200] flex items-end sm:items-center justify-center p-4" aria-modal="true" role="dialog">
        <div class="absolute inset-0 bg-gray-900/50" @click="$store.pwaInstall.closeHelp()"></div>
        <div class="relative w-full max-w-md rounded-lg bg-white dark:bg-gray-800 shadow-xl border border-gray-200 dark:border-gray-700 p-5">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Install Route Connect</h2>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">On iPhone/iPad, install this app from Safari:</p>
                </div>
                <button type="button" @click="$store.pwaInstall.closeHelp()" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200" aria-label="Close">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <ol class="mt-4 space-y-2 text-sm text-gray-700 dark:text-gray-300 list-decimal list-inside">
                <li>Tap the Share button in Safari.</li>
                <li>Scroll down and tap <span class="font-medium">Add to Home Screen</span>.</li>
                <li>Tap <span class="font-medium">Add</span>.</li>
            </ol>
            <div class="mt-5 flex justify-end gap-3">
                <button type="button" @click="$store.pwaInstall.dismiss()" class="px-4 py-2 text-sm font-medium rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700">Don't show again</button>
                <button type="button" @click="$store.pwaInstall.closeHelp()" class="px-4 py-2 text-sm font-medium rounded-lg bg-primary text-white hover:bg-primary-hover">Got it</button>
            </div>
        </div>
    </div>
</nav>