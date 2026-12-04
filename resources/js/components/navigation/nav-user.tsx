import { SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar'
import { useMobileNavigation } from '@/hooks/use-mobile-navigation'
import { Link, router, usePage } from '@inertiajs/react'
import { LogOut, Settings } from 'lucide-react'

export function NavUserActions() {
  const cleanup = useMobileNavigation()
  const { url } = usePage()
  const isSettingsActive = url.split('?')[0].startsWith('/settings')

  const handleLogout = () => {
    cleanup()
    router.post('/logout')
    router.flushAll()
  }

  return (
    <SidebarMenu>
      <SidebarMenuItem>
        <SidebarMenuButton
          asChild
          isActive={isSettingsActive}
          className={
            `gap-3 px-4 py-3 ${
              isSettingsActive
                ? 'bg-primary/10 text-primary dark:bg-white/15 dark:text-white'
                : 'text-white dark:text-white/80'
            }`
          }
        >
          <Link href="/settings/profile" onClick={cleanup}>
            <Settings className="size-4" />
            <span>Settings</span>
          </Link>
        </SidebarMenuButton>
      </SidebarMenuItem>
      <SidebarMenuItem>
        <SidebarMenuButton asChild className="gap-3 px-4 py-3 text-white dark:text-white/80">
          <button type="button" onClick={handleLogout}>
            <LogOut className="size-4" />
            <span>Log out</span>
          </button>
        </SidebarMenuButton>
      </SidebarMenuItem>
    </SidebarMenu>
  )
}
