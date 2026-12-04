import { NavMain } from '@/components/navigation/nav-main'
import { NavUserActions } from '@/components/navigation/nav-user'
import {
  Sidebar,
  SidebarContent,
  SidebarFooter,
  SidebarHeader,
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
} from '@/components/ui/sidebar'
import { Link } from '@inertiajs/react'
import AppLogo from '@/components/app-logo'

export function AppSidebar() {
  return (
    <Sidebar collapsible="icon" variant="floating">
      <SidebarHeader>
        <SidebarMenu>
          <SidebarMenuItem>
            <SidebarMenuButton
              size="lg"
              asChild
              className="bg-transparent text-white hover:bg-white/10 hover:text-white"
            >
              <Link href="/dashboard" className="flex items-center gap-3">
                <div className="flex size-9 shrink-0 items-center justify-center rounded-full border-2 border-white/40">
                  <AppLogo />
                </div>

                <div className="flex flex-col leading-tight group-data-[collapsible=icon]:hidden">
                  <span className="text-base font-bold tracking-wider text-white">
                    CIC KMS
                  </span>
                  <span className="text-xs font-medium text-white/80">
                    Research Repository
                  </span>
                </div>
              </Link>
            </SidebarMenuButton>
          </SidebarMenuItem>
        </SidebarMenu>
      </SidebarHeader>

      {/* The only spacing between the title block and the tabs */}
      <SidebarContent className="mt-6">
        <NavMain />
      </SidebarContent>

      <SidebarFooter>
        <NavUserActions />
      </SidebarFooter>
    </Sidebar>
  )
}