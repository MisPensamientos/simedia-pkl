import BackgroundPaths from '@/components/kokonutui/background-paths'
import LanguageToggle from '@/components/layout/LanguageToggle'
import ModeToggle from '@/components/layout/ModeToggle'
import { useLocale } from '@/components/LocaleProvider'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { InputGroup, InputGroupAddon, InputGroupButton, InputGroupInput } from '@/components/ui/input-group'
import { Label } from '@/components/ui/label'
import { Head, useForm } from '@inertiajs/react'
import { Eye, EyeSlash, Warning } from '@phosphor-icons/react'
import { useState, type FormEvent } from 'react'

type LoginForm = {
  email: string
  password: string
}

/**
 * Sign-in screen.
 *
 * Hierarchy, top to bottom: the product's mark and name (identity), the screen's own name as the
 * page's one h1, a single line of scope, then the form. Left-aligned inside a bordered card with no
 * shadow — app surfaces are separated by a tone step or a border, never both. The submit uses the
 * primary ink rather than the brand hue: `--brand` is reserved for the mark.
 *
 * The sign-in form is the whole job, so the main control is the last thing in reading order and the
 * only filled button on screen. Parts of the reference template with no backend behind them (social
 * sign-in, password reset, account creation, a "keep me logged in" box) stay absent.
 */
const Login = ({ status }: { status?: string | null }) => {
  const { t } = useLocale()
  const { data, setData, post, processing, errors, clearErrors } = useForm<LoginForm>({
    email: '',
    password: '',
  })
  const [showPassword, setShowPassword] = useState(false)
  const [tooManyAttempts, setTooManyAttempts] = useState(false)

  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    setTooManyAttempts(false)

    post('/login', {
      onError: (fieldErrors) => {
        const first = Object.keys(fieldErrors)[0]

        if (first) {
          document.getElementById(first)?.focus()
        }
      },
      onHttpException: (response) => {
        if (response.status !== 429) {
          return
        }

        setTooManyAttempts(true)
        clearErrors()

        return false
      },
    })
  }

  return (
    <main className='min-h-svh bg-background text-foreground'>
      <Head title='Sign in · simedia' />
      <div className='fixed top-3 right-4 z-20 flex items-center gap-1.5 sm:right-6'>
        <LanguageToggle />
        <ModeToggle />
      </div>
      <BackgroundPaths className='min-h-svh bg-background px-4 py-10' count={40} spread={0.55} angle={-12} speed={0.35} interactive>
      <div className='relative z-10 flex w-full max-w-[25rem] flex-col gap-8'>
        {/* The wordmark carries the product name. It is a wordmark, not a picture, so it is set
            in the heading face at bold weight and needs no per-theme image variant. */}
        <p className='font-heading text-center text-4xl leading-none font-bold tracking-tight'>
          SIMEDIA
        </p>

        <Card className='gap-0'>
          <CardHeader className='gap-1.5 pb-4'>
            <CardTitle>
              <h1 className='font-heading m-0 text-2xl leading-8 font-semibold tracking-tight'>{t('Sign in')}</h1>
            </CardTitle>
            <CardDescription>{t('Enter your username and password to continue.')}</CardDescription>
          </CardHeader>

          <CardContent>
            {status && (
              <p role='status' className='text-muted-foreground mb-4 text-sm'>
                {status}
              </p>
            )}

            {tooManyAttempts && (
              <Alert variant='destructive' className='mb-4'>
                <Warning />
                <AlertDescription>{t('Too many attempts. Wait a moment and try again.')}</AlertDescription>
              </Alert>
            )}
            <form onSubmit={submit} className='flex flex-col gap-4'>
              <div className='flex flex-col gap-2'>
                <Label htmlFor='email'>{t('Username')}</Label>
                <Input
                  id='email'
                  name='email'
                  type='text'
                  autoComplete='username'
                  autoFocus
                  required
                  placeholder={t('Enter your username')}
                  value={data.email}
                  onChange={(event) => {
                    setData('email', event.target.value)
                    clearErrors('email')
                  }}
                  aria-invalid={errors.email ? true : undefined}
                  aria-describedby={errors.email ? 'email-error' : undefined}
                  className='h-11 rounded-lg px-3'
                />
                {errors.email && (
                  <p id='email-error' role='alert' className='text-destructive text-sm'>
                    {errors.email}
                  </p>
                )}
              </div>

              <div className='flex flex-col gap-2'>
                <Label htmlFor='password'>{t('Password')}</Label>
                <InputGroup className='h-11 w-full min-w-0 rounded-lg'>
                  <InputGroupInput
                    id='password'
                    name='password'
                    type={showPassword ? 'text' : 'password'}
                    autoComplete='current-password'
                    required
                    placeholder={t('Enter your password')}
                    value={data.password}
                    onChange={(event) => {
                      setData('password', event.target.value)
                      clearErrors('password')
                    }}
                    aria-invalid={errors.password ? true : undefined}
                    aria-describedby={errors.password ? 'password-error' : undefined}
                    className='h-11 min-w-0 flex-1'
                  />
                  <InputGroupAddon align='inline-end'>
                    <InputGroupButton
                      type='button'
                      size='icon-sm'
                      onClick={() => setShowPassword((current) => !current)}
                      aria-label={showPassword ? t('Hide password') : t('Show password')}
                      aria-pressed={showPassword}
                    >
                      {showPassword ? <EyeSlash /> : <Eye />}
                    </InputGroupButton>
                  </InputGroupAddon>
                </InputGroup>
                {errors.password && (
                  <p id='password-error' role='alert' className='text-destructive text-sm'>
                    {errors.password}
                  </p>
                )}
              </div>

              <Button type='submit' disabled={processing} className='mt-2 h-11 w-full'>
                {processing ? t('Signing in…') : t('Sign in')}
              </Button>
            </form>
          </CardContent>

          <CardFooter className='border-border/60 mt-(--card-spacing) border-t pt-4'>
            <p className='text-muted-foreground text-xs'>
              {t('Accounts are created by the workspace operator. Contact them if you need access.')}
            </p>
          </CardFooter>
        </Card>
      </div>
      </BackgroundPaths>
    </main>
  )
}

export default Login
