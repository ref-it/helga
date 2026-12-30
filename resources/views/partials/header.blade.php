<flux:navbar class="flex h-[4rem] shrink-0 items-center gap-x-4 border-b border-zinc-200 dark:border-zinc-700 bg-zinc-100 dark:bg-zinc-800 px-6 sm:gap-x-6 sm:px-8 {{ auth()->guest() ? 'lg:px-0' : '' }} z-10 print:hidden">
    <flux:sidebar.toggle class="lg:hidden" icon="menu" />
    {{-- guests have no sidebar on wide screens, so the brand sits here instead; the wrapper then
         takes over the navbar's padding, so it lines up with the page content --}}
    @guest
        <div class="flex w-full max-w-7xl mx-auto lg:px-8">
            <a wire:navigate href="/" class="hidden lg:flex items-center">
                @include('partials.brand')
            </a>
    @endguest
    {{-- -mr-1 offsets the profile button's own padding, so the avatar itself sits on the content edge --}}
    <div class="flex items-center gap-x-2 ml-auto -mr-1">
        <flux:dropdown>
            @auth
                <flux:profile :chevron="false" avatar="{{ auth()->user()->avatar }}" avatar:name="{{ auth()->user()->name }}" />
            @else
                <flux:profile :chevron="false" avatar:name="?" />
            @endauth

            <flux:navmenu class="w-64">
                @auth
                    <div class="px-2 py-1.5" role="none">
                        <p class="truncate text-zinc-800 dark:text-white font-semibold" role="none">{{ auth()->user()->name }}</p>
                        @can('admin', Auth::user())
                            <p class="text-sm text-zinc-500 dark:text-zinc-400" role="none">{{ __('roles.admin') }}</p>
                        @else
                            <p class="text-sm text-zinc-500 dark:text-zinc-400" role="none">{{ __('roles.user') }}</p>
                        @endcan
                    </div>
                    <flux:navmenu.separator />
                @endauth
                
                @auth
                    <form method="post" action="{{ route('logout') }}">
                        @csrf
                        <flux:navmenu.item type="submit" icon="log-out">{{ __('common.logout') }}</flux:navmenu.item>
                    </form>
                @else
                    <flux:navmenu.item icon="log-in" href="{{ route('login') }}">{{ __('common.login') }}</flux:navmenu.item>
                @endauth

                <flux:navmenu.separator />

                @include('info')

                <flux:navmenu.separator />

                <flux:navmenu.item href="{{ route('imprint') }}" target="_blank" rel="noopener noreferrer">{{ __('common.imprint') }}</flux:navmenu.item>
                <flux:navmenu.item href="{{ route('privacy') }}" target="_blank" rel="noopener noreferrer">{{ __('common.privacyPolicy') }}</flux:navmenu.item>
                <flux:navmenu.item href="{{ route('accessibility') }}" target="_blank" rel="noopener noreferrer">{{ __('common.accessibility') }}</flux:navmenu.item>
            </flux:navmenu>
        </flux:dropdown>
    </div>
    @guest
        </div>
    @endguest
</flux:navbar>