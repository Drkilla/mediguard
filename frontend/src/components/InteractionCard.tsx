import { Card, CardContent, Typography, Chip, Stack, Box } from '@mui/material'
import type { Interaction } from '../hooks/useInteractions'
import { severityColors } from '../theme'

interface Props {
  interaction: Interaction
}

const severityLabels: Record<string, string> = {
  CI: 'Contre-indication',
  AD: 'Association deconseillee',
  PE: 'Precaution d\'emploi',
  APEC: 'A prendre en compte',
}

export default function InteractionCard({ interaction }: Props) {
  const color = severityColors[interaction.severity as keyof typeof severityColors] ?? '#9e9e9e'

  return (
    <Card
      sx={{
        mb: 1.5,
        borderLeft: `4px solid ${color}`,
      }}
    >
      <CardContent sx={{ pb: '12px !important' }}>
        <Stack direction="row" spacing={1} alignItems="center" sx={{ mb: 1 }}>
          <Chip
            label={severityLabels[interaction.severity] ?? interaction.severity}
            size="small"
            sx={{ backgroundColor: color, color: '#fff', fontWeight: 600 }}
          />
          <Chip
            label={interaction.matchType}
            size="small"
            variant="outlined"
          />
        </Stack>
        <Typography variant="subtitle2" fontWeight={600}>
          {interaction.substanceA} + {interaction.substanceB}
        </Typography>
        <Box sx={{ mt: 1 }}>
          <Typography variant="body2" color="text.secondary">
            <strong>Risque :</strong> {interaction.clinicalRisk}
          </Typography>
          {interaction.mechanism && (
            <Typography variant="body2" color="text.secondary">
              <strong>Mecanisme :</strong> {interaction.mechanism}
            </Typography>
          )}
          <Typography variant="body2" color="text.secondary">
            <strong>Conduite a tenir :</strong> {interaction.recommendation}
          </Typography>
        </Box>
      </CardContent>
    </Card>
  )
}
