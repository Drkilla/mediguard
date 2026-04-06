import { Card, CardContent, Typography, Chip, Stack, Button, Box } from '@mui/material'
import type { Treatment } from '../hooks/useTreatments'

interface Props {
  treatment: Treatment
  onStop: () => void
  onModify: () => void
}

export default function TreatmentCard({ treatment, onStop, onModify }: Props) {
  return (
    <Card sx={{ mb: 1.5 }}>
      <CardContent sx={{ pb: '12px !important' }}>
        <Stack direction="row" justifyContent="space-between" alignItems="flex-start">
          <Box>
            <Typography variant="subtitle1" fontWeight={600}>
              {treatment.denomination}
            </Typography>
            <Typography variant="body2" color="text.secondary" sx={{ mb: 0.5 }}>
              DCI : {treatment.activeSubstances.join(', ')}
            </Typography>
            <Stack direction="row" spacing={1} sx={{ mt: 1 }}>
              <Chip label={treatment.dose} size="small" variant="outlined" />
              <Chip label={treatment.frequency} size="small" variant="outlined" />
              <Chip label={treatment.route} size="small" variant="outlined" />
            </Stack>
          </Box>
          <Stack direction="row" spacing={1}>
            <Button size="small" onClick={onModify}>
              Modifier posologie
            </Button>
            <Button size="small" color="error" onClick={onStop}>
              Arreter
            </Button>
          </Stack>
        </Stack>
      </CardContent>
    </Card>
  )
}
