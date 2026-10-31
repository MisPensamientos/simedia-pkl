import { useForm } from '@inertiajs/react'
import { useState, type FormEvent } from 'react'

type LoginForm = {
  email: string
  password: string
}

const Login = ({ status }: { status?: string | null }) => {
  const { data, setData, post, processing, errors } = useForm<LoginForm>({
    email: '',
    password: '',
  })
  const [tooManyAttempts, setTooManyAttempts] = useState(false)

  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    setTooManyAttempts(false)

    post('/login', {
      onHttpException: (response) => {
        if (response.status !== 429) {
          return
        }

        setTooManyAttempts(true)

        return false
      },
    })
  }

  return (
    <main className='flex min-h-svh items-center justify-center px-6'>
      <div className='w-full max-w-sm'>
        <h1 className='font-heading text-3xl font-medium'>Sign in</h1>
        <p className='mt-2 text-sm text-muted-foreground'>Sign in to manage your content.</p>

        {status && (
          <p role='status' className='mt-4 text-sm text-muted-foreground'>
            {status}
          </p>
        )}

        {tooManyAttempts && (
          <p role='alert' className='mt-4 text-sm text-destructive'>
            Too many attempts. Try again later.
          </p>
        )}

        <form onSubmit={submit} className='mt-6 flex flex-col gap-4' noValidate>
          <div className='flex flex-col gap-1.5'>
            <label htmlFor='email' className='text-sm font-medium'>
              Email
            </label>
            <input
              id='email'
              name='email'
              type='email'
              autoComplete='email'
              autoFocus
              value={data.email}
              onChange={(event) => setData('email', event.target.value)}
              aria-invalid={errors.email ? true : undefined}
              aria-describedby={errors.email ? 'email-error' : undefined}
              className='h-9 rounded-md border border-input bg-transparent px-2.5 text-base outline-none focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/40 aria-invalid:border-destructive md:text-sm'
            />
            {errors.email && (
              <p id='email-error' className='text-sm text-destructive'>
                {errors.email}
              </p>
            )}
          </div>

          <div className='flex flex-col gap-1.5'>
            <label htmlFor='password' className='text-sm font-medium'>
              Password
            </label>
            <input
              id='password'
              name='password'
              type='password'
              autoComplete='current-password'
              value={data.password}
              onChange={(event) => setData('password', event.target.value)}
              aria-invalid={errors.password ? true : undefined}
              aria-describedby={errors.password ? 'password-error' : undefined}
              className='h-9 rounded-md border border-input bg-transparent px-2.5 text-base outline-none focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/40 aria-invalid:border-destructive md:text-sm'
            />
            {errors.password && (
              <p id='password-error' className='text-sm text-destructive'>
                {errors.password}
              </p>
            )}
          </div>

          <button
            type='submit'
            disabled={processing}
            className='h-9 rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-50'
          >
            Sign in
          </button>
        </form>
      </div>
    </main>
  )
}

export default Login
