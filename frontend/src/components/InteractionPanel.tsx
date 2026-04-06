import { Typography, Box, CircularProgress, Fade } from '@mui/material'
import { useInteractions } from '../hooks/useInteractions'
import InteractionCard from './InteractionCard'

interface Props {
  patientId: string
}

export default function InteractionPanel({ patientId }: Props) {
  const { data: interactions, isLoading } = useInteractions(patientId)

  return (
    <Box>
      <Typography variant="h6" sx={{ mb: 2 }}>
        Interactions detectees ({interactions?.length ?? 0})
      </Typography>
      {isLoading && <CircularProgress size={24} />}
      {interactions && interactions.length === 0 && (
        <Typography variant="body2" color="text.secondary">
          Aucune interaction detectee.
        </Typography>
      )}
      {interactions?.map((interaction, idx) => (
        <Fade in key={`${interaction.substanceA}-${interaction.substanceB}-${idx}`} timeout={500}>
          <div>
            <InteractionCard interaction={interaction} />
          </div>
        </Fade>
      ))}
    </Box>
  )
}
