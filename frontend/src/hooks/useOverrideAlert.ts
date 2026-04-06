import { useMutation, useQueryClient } from '@tanstack/react-query'
import { api, DEMO_USER_ID } from '../api/client'

interface OverridePayload {
  alertId: string
  justification: string
}

export function useOverrideAlert(patientId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: async (payload: OverridePayload) => {
      await api.post(`/api/alerts/${payload.alertId}/override`, {
        userId: DEMO_USER_ID,
        justification: payload.justification,
      })
    },
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['alerts', patientId] })
    },
  })
}
