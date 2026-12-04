import { AppContent } from '@/components/app-content'
import { AppShell } from '@/components/app-shell'
import { AppSidebar } from '@/components/navigation/app-sidebar'
import { SidebarTrigger, useSidebar } from '@/components/ui/sidebar'
import { UserInfo } from '@/components/user-info'
import { type SharedData } from '@/types'
import {
  Breadcrumb,
  BreadcrumbItem,
  BreadcrumbLink,
  BreadcrumbList,
  BreadcrumbPage,
  BreadcrumbSeparator,
} from '@/components/ui/breadcrumb'
import { Button } from '@/components/ui/button'
import AppLogo from '@/components/app-logo'
import { Link, router, usePage } from '@inertiajs/react'
import { Fragment, memo, useEffect } from 'react'

interface AppLayoutProps {
  children: React.ReactNode
  title?: string
  /** Guests get this true — hides the app nav sidebar entirely. */
  hideSidebar?: boolean
  /** Optional content shown in the top header bar, just before user information. */
  headerContent?: React.ReactNode
}

function RouterSidebarCloser() {
  const { setOpenMobile } = useSidebar()
  useEffect(() => {
    const unsubStart = router.on('start', () => { setOpenMobile(false) })
    const unsubFinish = router.on('finish', () => {})
    return () => {
      unsubStart()
      unsubFinish()
    }
  }, [setOpenMobile])
  return null
}

function AppLayout({ children, title = '', hideSidebar = false, headerContent }: AppLayoutProps) {
  const {
    url,
    props: { auth, ownFaculty, active_role },
  } = usePage<SharedData>()
  const isFacultyDirectory = url.split('?')[0] === '/faculty/faculty-list'
  const showViewProfile = active_role === 'Faculty' && isFacultyDirectory && !!ownFaculty

  const pageTitle = getPageTitle(title, url)
  const breadcrumbs = getBreadcrumbs(pageTitle, url, hideSidebar)

  return (
    <AppShell variant="sidebar">
      {!hideSidebar && <AppSidebar />}
      <AppContent variant="sidebar" className="min-w-0 bg-white dark:bg-neutral-950">
        <RouterSidebarCloser />
        <header className="sticky top-3 z-20 mx-3 mt-3 shrink-0 rounded-xl border-[0.4px] border-[#e2eafc] bg-[#edf2fb]/85 p-2 backdrop-blur-md dark:border-neutral-700 dark:bg-neutral-800/85">
          <div className="flex h-14 items-center justify-between gap-3 px-3 sm:px-4 lg:px-6">
            <div className="flex min-w-0 flex-1 items-center gap-2.5">
              {hideSidebar ? (
                /* Guests have no sidebar to minimize, so keep the logo link for them */
                <Link href="/" className="flex shrink-0 items-center gap-2" aria-label="MCIIS Repository home">
                  <AppLogo />
                  <span className="hidden text-sm font-semibold tracking-tight text-slate-900 sm:inline">CIC KMS</span>
                </Link>
              ) : (
                /* Minimize / expand icon replaces the logo + "MCIIS Repository" text.
                   Visible on every screen size (it was lg:hidden before). */
                <SidebarTrigger className="h-9 w-9 shrink-0" aria-label="Toggle sidebar" />
              )}
              <span aria-hidden="true" className="mx-1 h-5 w-px shrink-0 bg-slate-200 dark:bg-neutral-600" />
              <Breadcrumb className="min-w-0">
                <BreadcrumbList className="flex-nowrap gap-1 overflow-hidden text-sm sm:gap-1.5">
                  {breadcrumbs.map((item, index) => (
                    <Fragment key={`${item.label}-${item.href ?? 'current'}`}>
                      {index > 0 && <BreadcrumbSeparator className="text-slate-400" />}
                      <BreadcrumbItem className="min-w-0 shrink">
                        {item.href ? (
                          <BreadcrumbLink asChild className="max-w-40 truncate rounded-md px-2 py-1 text-slate-500 no-underline transition-colors hover:bg-slate-200 hover:text-black hover:no-underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 sm:max-w-56 dark:text-neutral-300 dark:hover:bg-neutral-700 dark:hover:text-white">
                            <Link href={item.href}>{item.label}</Link>
                          </BreadcrumbLink>
                        ) : (
                          <BreadcrumbPage className="max-w-48 truncate px-1 py-1 font-medium text-slate-800 sm:max-w-72 dark:text-neutral-100" title={item.label}>
                            {item.label}
                          </BreadcrumbPage>
                        )}
                      </BreadcrumbItem>
                    </Fragment>
                  ))}
                </BreadcrumbList>
              </Breadcrumb>
            </div>
            {headerContent && (
              <div className="hidden w-full max-w-md min-w-0 md:block">{headerContent}</div>
            )}
            {!hideSidebar && auth.user && (
              <div
                className={`ml-auto flex min-w-0 shrink-0 flex-row-reverse items-center justify-end gap-3 ${
                  showViewProfile ? 'max-w-[70%] sm:max-w-none' : 'max-w-[48%] sm:max-w-[300px]'
                }`}
              >
                <UserInfo user={auth.user} showEmail />
                {showViewProfile && ownFaculty && (
                  <Button
                    asChild
                    className="mr-3 h-10 shrink-0 rounded-xl px-4 dark:border-[#00509d] dark:bg-[#00509d] dark:text-white dark:hover:bg-[#00447f]"
                  >
                    <Link href={`/faculty/${ownFaculty.id}`}>View My Profile</Link>
                  </Button>
                )}
              </div>
            )}
          </div>
        </header>
        <div className="flex-1 bg-white px-3 py-3 dark:bg-neutral-950">
          <div className="min-h-full rounded-xl bg-[#EAF4F4] p-4 sm:p-6 dark:bg-neutral-800">
            {children}
          </div>
        </div>
      </AppContent>
    </AppShell>
  )
}

function getPageTitle(title: string, url: string) {
  if (title.trim()) return title

  const path = url.split('?')[0]
  const pageTitles: Array<[RegExp, string]> = [
    [/^\/(?:staff\/|faculty\/|student\/)?dashboard(?:\/|$)/, 'Dashboard'],
    [/^\/users(?:\/|$)/, 'User Management'],
    [/^\/admin\/students(?:\/|$)/, 'Student Management'],
    [/^\/admin\/research-alignments(?:\/|$)/, 'Research Alignment Management'],
    [/^\/faculty(?:\/|$)/, 'Faculty'],
    [/^\/(?:staff\/)?research(?:\/|$)/, 'Research'],
    [/^\/(?:staff\/)?reports(?:\/|$)/, 'Reports & Analytics'],
    [/^\/logs(?:\/|$)/, 'Logs'],
    [/^\/settings(?:\/|$)/, 'Settings'],
    [/^\/(?:faculty|staff|student)?\/?access-requests(?:\/|$)/, 'Access Requests'],
    [/^\/(?:staff\/|faculty\/|student\/)?browse(?:\/|$)/, 'Browse Research'],
    [/^\/my-researches(?:\/|$)/, 'My Researches'],
    [/^\/file-access-requests(?:\/|$)/, 'File Access Requests'],
    [/^\/settings\/profile(?:\/|$)/, 'Profile Settings'],
    [/^\/settings\/appearance(?:\/|$)/, 'Appearance Settings'],
  ]

  return pageTitles.find(([pattern]) => pattern.test(path))?.[1] ?? 'MCIIS Repository'
}

interface BreadcrumbEntry {
  label: string
  href?: string
}

function getBreadcrumbs(title: string, url: string, hideSidebar: boolean): BreadcrumbEntry[] {
  const path = url.split(/[?#]/)[0].replace(/\/+$/, '') || '/'
  const ancestors: BreadcrumbEntry[] = []
  const section = getBreadcrumbSection(path, hideSidebar)

  if (path === '/dashboard' && title !== 'Admin Dashboard') {
    ancestors.push({ label: 'Admin Dashboard', href: '/dashboard' })
  }

  const facultyEdit = path.match(/^\/faculty\/(\d+)\/edit$/)
  const researchEdit = path.match(/^\/research\/(\d+)\/edit$/)

  if (section && section.label !== title) {
    ancestors.push(section)
  }

  if (facultyEdit) {
    const facultyName = title.replace(/^Edit\s+/, '').replace(/\s+-\s+Faculty$/, '')
    ancestors.push({ label: facultyName, href: `/faculty/${facultyEdit[1]}` })
  } else if (researchEdit) {
    ancestors.push({ label: 'Research Details', href: `/research/${researchEdit[1]}` })
  }

  return [...ancestors, { label: title }]
}

function getBreadcrumbSection(path: string, isGuest: boolean): BreadcrumbEntry | undefined {
  if (/^\/admin\/students\/.+/.test(path)) {
    return { label: 'Student Management', href: '/admin/students' }
  }
  if (/^\/admin\/research-alignments\/.+/.test(path)) {
    return { label: 'Research Alignment Management', href: '/admin/research-alignments' }
  }
  if (/^\/users\/.+/.test(path)) {
    return { label: 'User Management', href: '/users' }
  }
  if (/^\/faculty\/(?:create|\d+(?:\/edit)?)$/.test(path)) {
    return { label: 'Faculty', href: '/faculty' }
  }
  if (/^\/research\/(?:create|\d+(?:\/edit|\/details)?)$/.test(path)) {
    return { label: isGuest ? 'Browse Research' : 'Research', href: isGuest ? '/browse' : '/research' }
  }
  if (/^\/file-access-requests\/[^/]+\/review$/.test(path)) {
    return { label: 'File Access Requests', href: '/file-access-requests' }
  }
  if (/^\/logs\/[^/]+\/[^/]+\/(?:details|download)$/.test(path)) {
    return { label: 'Logs', href: '/logs/user-audit' }
  }
  return undefined
}

export default memo(AppLayout)