import { useState } from 'react'
import { Typography, Box, CircularProgress } from '@mui/material'
import { useTreatments, type Treatment } from '../hooks/useTreatments'
import { useStopTreatment } from '../hooks/useStopTreatment'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { api, DEMO_USER_ID } from '../api/client'
import TreatmentCard from './TreatmentCard'
import StopTreatmentDialog from './StopTreatmentDialog'
import ModifyPosologyDialog from './ModifyPosologyDialog'

interface Props {
  patientId: string
}

export default function TreatmentList({ patientId }: Props) {
  const { data: treatments, isLoading } = useTreatments(patientId)
  const stopMutation = useStopTreatment()
  const queryClient = useQueryClient()

  const modifyMutation = useMutation({
    mutationFn: async (payload: {
      patientId: string
      treatmentId: string
      dose: string
      frequency: string
      route: string
      reason: string
    }) => {
      await api.post(
        `/api/patients/${payload.patientId}/treatments/${payload.treatmentId}/modify-posology`,
        {
          dose: payload.dose,
          frequency: payload.frequency,
          route: payload.route,
          reason: payload.reason,
          modifiedBy: DEMO_USER_ID,
        },
      )
    },
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['treatments', patientId] })
      void queryClient.invalidateQueries({ queryKey: ['interactions', patientId] })
    },
  })

  const [stopTarget, setStopTarget] = useState<Treatment | null>(null)
  const [modifyTarget, setModifyTarget] = useState<Treatment | null>(null)

  if (isLoading) return <CircularProgress size={24} />

  return (
    <Box>
      <Typography variant="h6" sx={{ mb: 2 }}>
        Traitements actifs ({treatments?.length ?? 0})
      </Typography>
      {treatments && treatments.length === 0 && (
        <Typography variant="body2" color="text.secondary">
          Aucun traitement actif. Recherchez un medicament pour commencer.
        </Typography>
      )}
      {treatments?.map((t) => (
        <TreatmentCard
          key={t.treatmentId}
          treatment={t}
          onStop={() => setStopTarget(t)}
          onModify={() => setModifyTarget(t)}
        />
      ))}

      <StopTreatmentDialog
        open={!!stopTarget}
        treatmentName={stopTarget?.denomination ?? ''}
        onClose={() => setStopTarget(null)}
        isLoading={stopMutation.isPending}
        onSubmit={(reason) => {
          if (!stopTarget) return
          stopMutation.mutate(
            { patientId, treatmentId: stopTarget.treatmentId, reason, stoppedBy: DEMO_USER_ID },
            { onSuccess: () => setStopTarget(null) },
          )
        }}
      />

      <ModifyPosologyDialog
        treatment={modifyTarget}
        onClose={() => setModifyTarget(null)}
        isLoading={modifyMutation.isPending}
        onSubmit={(data) => {
          if (!modifyTarget) return
          modifyMutation.mutate(
            { patientId, treatmentId: modifyTarget.treatmentId, ...data },
            { onSuccess: () => setModifyTarget(null) },
          )
        }}
      />
    </Box>
  )
}
