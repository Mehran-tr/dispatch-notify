// Thin client for the Dispatch Notify API. Errors surface as ApiError with the RFC 9457 body.

export interface ProblemDetails {
  title: string
  status: number
  detail?: string
  violations?: { field: string; message: string }[]
}

export class ApiError extends Error {
  constructor(public readonly problem: ProblemDetails) {
    super(problem.detail ?? problem.violations?.map((v) => `${v.field}: ${v.message}`).join(', ') ?? problem.title)
  }
}

export interface SubscriptionView {
  id: string
  channel: 'web_push' | 'fcm'
  status: 'active' | 'revoked'
  userAgent: string | null
  createdAt: string
  lastSeenAt: string
}

async function request<T>(method: string, path: string, body?: unknown): Promise<T> {
  const response = await fetch(path, {
    method,
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-Api-Key': import.meta.env.VITE_API_KEY,
    },
    body: body === undefined ? undefined : JSON.stringify(body),
  })

  if (response.status === 204) {
    return undefined as T
  }

  const payload: unknown = await response.json().catch(() => ({ title: response.statusText, status: response.status }))
  if (!response.ok) {
    throw new ApiError(payload as ProblemDetails)
  }

  return payload as T
}

export function registerWebPush(userId: string, subscription: PushSubscription): Promise<{ id: string }> {
  const json = subscription.toJSON()

  return request('POST', '/v1/subscriptions', {
    userId,
    channel: 'web_push',
    endpoint: json.endpoint,
    keys: json.keys,
    userAgent: navigator.userAgent,
  })
}

export function revokeSubscription(id: string): Promise<void> {
  return request('DELETE', `/v1/subscriptions/${encodeURIComponent(id)}`)
}

export async function listSubscriptions(userId: string): Promise<SubscriptionView[]> {
  const { data } = await request<{ data: SubscriptionView[] }>('GET', `/v1/users/${encodeURIComponent(userId)}/subscriptions`)
  return data
}
