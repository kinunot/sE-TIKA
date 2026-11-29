import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api, errorMessage } from '../lib/api'
import type { NotificationsResponse } from '../lib/types'

const queryKey = ['notifications'] as const

export default function useNotifications() {
  const queryClient = useQueryClient()
  const query = useQuery({
    queryKey,
    queryFn: async () => (await api.get<NotificationsResponse>('/notifications')).data,
    refetchInterval: () => (document.hidden ? false : 60_000),
    refetchIntervalInBackground: false,
    refetchOnWindowFocus: true,
  })

  const markReadMutation = useMutation({
    mutationFn: async (ids?: number[]) => (
      await api.post<{ unread_count: number }>('/notifications/read', ids === undefined ? {} : { ids })
    ).data,
    onMutate: async (ids) => {
      await queryClient.cancelQueries({ queryKey })
      const previous = queryClient.getQueryData<NotificationsResponse>(queryKey)
      if (previous) {
        const selected = ids === undefined ? null : new Set(ids)
        const newlyRead = previous.data.filter((notification) => (
          notification.read_at === null && (selected === null || selected.has(notification.id))
        )).length
        queryClient.setQueryData<NotificationsResponse>(queryKey, {
          ...previous,
          data: previous.data.map((notification) => (
            selected === null || selected.has(notification.id)
              ? { ...notification, read_at: notification.read_at ?? new Date().toISOString() }
              : notification
          )),
          unread_count: Math.max(0, previous.unread_count - newlyRead),
        })
      }

      return { previous }
    },
    onError: (_error, _ids, context) => {
      if (context?.previous) queryClient.setQueryData(queryKey, context.previous)
    },
    onSuccess: (result) => {
      queryClient.setQueryData<NotificationsResponse>(queryKey, (current) => (
        current ? { ...current, unread_count: result.unread_count } : current
      ))
    },
    onSettled: () => queryClient.invalidateQueries({ queryKey }),
  })

  const dismissMutation = useMutation({
    mutationFn: async (id: number) => api.delete(`/notifications/${id}`),
    onMutate: async (id) => {
      await queryClient.cancelQueries({ queryKey })
      const previous = queryClient.getQueryData<NotificationsResponse>(queryKey)
      if (previous) {
        const dismissed = previous.data.find((notification) => notification.id === id)
        queryClient.setQueryData<NotificationsResponse>(queryKey, {
          ...previous,
          data: previous.data.filter((notification) => notification.id !== id),
          unread_count: Math.max(0, previous.unread_count - (dismissed?.read_at === null ? 1 : 0)),
        })
      }

      return { previous }
    },
    onError: (_error, _id, context) => {
      if (context?.previous) queryClient.setQueryData(queryKey, context.previous)
    },
    onSettled: () => queryClient.invalidateQueries({ queryKey }),
  })

  const actionError = markReadMutation.error ?? dismissMutation.error

  return {
    ...query,
    markRead: (ids?: number[]) => markReadMutation.mutate(ids),
    dismiss: (id: number) => dismissMutation.mutate(id),
    actionError: actionError ? errorMessage(actionError) : null,
  }
}
