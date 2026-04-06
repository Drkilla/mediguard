import axios from 'axios'

export const api = axios.create({
  baseURL: 'http://localhost:8080',
  headers: {
    'Content-Type': 'application/json',
  },
})

export const DEMO_USER_ID = '00000000-0000-4000-a000-000000000001'
