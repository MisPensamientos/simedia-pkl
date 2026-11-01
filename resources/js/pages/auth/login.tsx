import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { InputGroup, InputGroupAddon, InputGroupButton, InputGroupInput } from '@/components/ui/input-group'
import { Label } from '@/components/ui/label'
import { useForm } from '@inertiajs/react'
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
    <main className='bg-muted/40 flex min-h-svh flex-col items-center justify-center px-4 py-10'>
      <div className='flex w-full max-w-[25rem] flex-col gap-8'>
        {/* The lockup carries the product name; each theme gets the variant that reads on it. */}
        <div className='flex justify-center'>
          <img
            src='/mock/Logo 2.png'
            alt='simedia'
            width={226}
            height={56}
            className='hidden h-14 w-auto object-contain dark:block'
          />
          <img
            src='/mock/Logo 2-light.png'
            alt='simedia'
            width={226}
            height={56}
            className='block h-14 w-auto object-contain dark:hidden'
          />
        </div>

        <Card className='gap-0'>
          <CardHeader className='gap-1.5 pb-4'>
            <CardTitle>
              <h1 className='font-heading m-0 text-2xl leading-8 font-semibold tracking-tight'>Sign in</h1>
            </CardTitle>
            <CardDescription>Enter your email and password to continue.</CardDescription>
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
                <AlertDescription>Too many attempts. Wait a moment and try again.</AlertDescription>
              </Alert>
            )}
            <form onSubmit={submit} className='flex flex-col gap-4'>
              <div className='flex flex-col gap-2'>
                <Label htmlFor='email'>Email</Label>
                <Input
                  id='email'
                  name='email'
                  type='email'
                  autoComplete='email'
                  autoFocus
                  required
                  placeholder='you@simedia.test'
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
                <Label htmlFor='password'>Password</Label>
                <InputGroup className='h-11 w-full min-w-0 rounded-lg'>
                  <InputGroupInput
                    id='password'
                    name='password'
                    type={showPassword ? 'text' : 'password'}
                    autoComplete='current-password'
                    required
                    placeholder='Enter your password'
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
                      aria-label={showPassword ? 'Hide password' : 'Show password'}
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
                {processing ? 'Signing in…' : 'Sign in'}
              </Button>
            </form>
          </CardContent>

          <CardFooter className='border-border/60 mt-(--card-spacing) border-t pt-4'>
            <p className='text-muted-foreground text-xs'>
              Accounts are created by the workspace operator. Contact them if you need access.
            </p>
          </CardFooter>
        </Card>
      </div>
    </main>
  )
}

export default Login
