import { Card, CardContent, Typography, Chip, Stack, Button, Box } from '@mui/material'
import type { Alert } from '../hooks/useAlerts'
import { severityColors } from '../theme'

interface Props {
  alert: Alert
  onAcknowledge: () => void
  onOverride: () => void
  onResolve: () => void
}

const statusLabels: Record<string, { label: string; color: 'error' | 'warning' | 'info' | 'success' }> = {
  PENDING: { label: 'En attente', color: 'error' },
  ACKNOWLEDGED: { label: 'Prise en compte', color: 'warning' },
  OVERRIDDEN: { label: 'Surchargee', color: 'info' },
  RESOLVED: { label: 'Resolue', color: 'success' },
}

export default function AlertCard({ alert, onAcknowledge, onOverride, onResolve }: Props) {
  const color = severityColors[alert.severity as keyof typeof severityColors] ?? '#9e9e9e'
  const statusInfo = statusLabels[alert.status] ?? { label: alert.status, color: 'info' as const }

  return (
    <Card sx={{ mb: 1.5, borderLeft: `4px solid ${color}` }}>
      <CardContent sx={{ pb: '12px !important' }}>
        <Stack direction="row" spacing={1} alignItems="center" sx={{ mb: 1 }}>
          <Chip
            label={alert.severity}
            size="small"
            sx={{ backgroundColor: color, color: '#fff', fontWeight: 600 }}
          />
          <Chip
            label={statusInfo.label}
            size="small"
            color={statusInfo.color}
            variant="outlined"
          />
        </Stack>
        <Typography variant="subtitle2" fontWeight={600}>
          {alert.substanceA} + {alert.substanceB}
        </Typography>
        <Typography variant="body2" color="text.secondary" sx={{ mt: 0.5 }}>
          {alert.clinicalRisk}
        </Typography>
        <Box sx={{ mt: 1.5 }}>
          <Stack direction="row" spacing={1}>
            {alert.status === 'PENDING' && (
              <Button size="small" variant="outlined" onClick={onAcknowledge}>
                Acquitter
              </Button>
            )}
            {(alert.status === 'PENDING' || alert.status === 'ACKNOWLEDGED') && (
              <Button size="small" variant="outlined" color="warning" onClick={onOverride}>
                Surcharger
              </Button>
            )}
            {alert.status === 'ACKNOWLEDGED' && (
              <Button size="small" variant="outlined" color="success" onClick={onResolve}>
                Resoudre
              </Button>
            )}
          </Stack>
        </Box>
      </CardContent>
    </Card>
  )
}
