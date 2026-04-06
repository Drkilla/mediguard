import { useState } from 'react'
import { Typography, Box, CircularProgress, Fade } from '@mui/material'
import { useAlerts } from '../hooks/useAlerts'
import { useAcknowledgeAlert } from '../hooks/useAcknowledgeAlert'
import { useOverrideAlert } from '../hooks/useOverrideAlert'
import { useResolveAlert } from '../hooks/useResolveAlert'
import AlertCard from './AlertCard'
import OverrideDialog from './OverrideDialog'

interface Props {
  patientId: string
}

export default function AlertPanel({ patientId }: Props) {
  const { data: alerts, isLoading } = useAlerts(patientId)
  const acknowledgeMutation = useAcknowledgeAlert(patientId)
  const overrideMutation = useOverrideAlert(patientId)
  const resolveMutation = useResolveAlert(patientId)

  const [overrideAlertId, setOverrideAlertId] = useState<string | null>(null)

  return (
    <Box>
      <Typography variant="h6" sx={{ mb: 2 }}>
        Alertes cliniques ({alerts?.length ?? 0})
      </Typography>
      {isLoading && <CircularProgress size={24} />}
      {alerts && alerts.length === 0 && (
        <Typography variant="body2" color="text.secondary">
          Aucune alerte active.
        </Typography>
      )}
      {alerts?.map((alert) => (
        <Fade in key={alert.alertId} timeout={500}>
          <div>
            <AlertCard
              alert={alert}
              onAcknowledge={() => acknowledgeMutation.mutate(alert.alertId)}
              onOverride={() => setOverrideAlertId(alert.alertId)}
              onResolve={() => resolveMutation.mutate(alert.alertId)}
            />
          </div>
        </Fade>
      ))}

      <OverrideDialog
        open={!!overrideAlertId}
        onClose={() => setOverrideAlertId(null)}
        isLoading={overrideMutation.isPending}
        onSubmit={(justification) => {
          if (!overrideAlertId) return
          overrideMutation.mutate(
            { alertId: overrideAlertId, justification },
            { onSuccess: () => setOverrideAlertId(null) },
          )
        }}
      />
    </Box>
  )
}
